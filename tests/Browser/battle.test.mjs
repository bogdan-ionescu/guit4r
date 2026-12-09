import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { mkdtemp, mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from 'playwright';

const port = process.env.BROWSER_TEST_PORT ?? '8765';
const baseUrl = `http://127.0.0.1:${port}`;
const start = '2030-01-01T12:00:00Z';
const matchup = '@riffmaker vs @stringpilot';
const comment = 'The first phrase sets up the response nicely.';
const voterHandle = '@listenerwithaverylongvoterhandle';

test('a challenge becomes a public, playable and scored battle', { timeout: 90_000 }, async (t) => {
    const work = await mkdtemp(join(tmpdir(), 'guit4r-browser-'));
    const clock = join(work, 'clock');
    const storage = join(work, 'storage');
    const database = join(work, 'database.sqlite');
    t.after(() => rm(work, { recursive: true, force: true }));
    await Promise.all([
        writeFile(clock, start),
        writeFile(database, ''),
        ...['app/private', 'framework/cache', 'framework/sessions', 'framework/views', 'logs']
            .map((directory) => mkdir(join(storage, directory), { recursive: true })),
    ]);

    const env = {
        ...process.env,
        APP_ENV: 'testing',
        APP_URL: baseUrl,
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_CONFIG_CACHE: join(work, 'config.php'),
        APP_ROUTES_CACHE: join(work, 'routes.php'),
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: database,
        DB_URL: '',
        FILESYSTEM_DISK: 'local',
        LARAVEL_STORAGE_PATH: storage,
        CACHE_STORE: 'array',
        MAIL_MAILER: 'array',
        BCRYPT_ROUNDS: '4',
        BATTLE_VOTING_MINUTES: '10080',
        SESSION_DRIVER: 'database',
        SESSION_LIFETIME: '20160',
        SESSION_DOMAIN: '',
        SESSION_SECURE_COOKIE: 'false',
        GUIT4R_BROWSER_CLOCK: clock,
    };

    execFileSync('php', ['artisan', 'migrate', '--force'], { env });
    execFileSync('php', ['tests/Browser/seed.php'], { env });

    const server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', 'public', 'tests/Browser/router.php'], {
        env,
        stdio: ['ignore', 'ignore', 'pipe'],
    });
    let serverLog = '';
    server.stderr.on('data', (data) => serverLog += data);
    t.after(async () => {
        if (server.exitCode === null && server.signalCode === null) {
            const stopped = once(server, 'exit');
            server.kill();
            await stopped;
        }
    });
    for (let attempt = 0; ; attempt++) {
        const ready = await fetch(`${baseUrl}/up`).then((response) => response.ok).catch(() => false);
        if (ready && server.exitCode === null) break;
        if (server.exitCode !== null || attempt === 49) throw Error(`Laravel did not start.\n${serverLog}`);
        await delay(100);
    }

    const browser = await chromium.launch();
    t.after(() => browser.close());
    const [challenger, opponent, spectator] = await Promise.all([
        browser.newPage({ baseURL: baseUrl }),
        browser.newPage({ baseURL: baseUrl }),
        browser.newPage({ baseURL: baseUrl, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }),
    ]);
    for (const page of [challenger, opponent, spectator]) page.setDefaultTimeout(5000);

    await challenger.goto('/');
    await challenger.getByRole('link', { name: 'Sign in', exact: true }).click();
    await signIn(challenger, 'riffmaker');
    await t.test('the battle directory filters with one link click', async () => {
        const directory = challenger.getByRole('list', { name: 'All battles' });
        const filters = challenger.getByRole('navigation', { name: 'Filter battles by status' });
        assert.equal(await challenger.getByRole('region', { name: 'Featured battle' }).count(), 0);
        assert.equal(await directory.getByRole('listitem').count(), 2);
        await filters.getByRole('link', { name: 'Declined', exact: true }).click();
        const declined = challenger.getByRole('list', { name: 'Declined battles', exact: true });
        await declined.getByRole('link', { name: `${voterHandle} vs @riffmaker`, exact: true }).waitFor();
        assert.equal(await declined.getByRole('listitem').count(), 1);
        assert.equal(await challenger.getByRole('heading', { name: 'All battles', exact: true }).count(), 0);
        assert.equal(await filters.getByRole('link', { name: 'Declined', exact: true }).getAttribute('aria-current'), 'page');
        await filters.getByRole('link', { name: 'All', exact: true }).click();
        assert.equal(await directory.getByRole('listitem').count(), 2);
    });
    const challenge = challenger.getByRole('button', { name: 'Challenge a guitarist', exact: true });
    assert.equal(await challenger.getByLabel('Opponent username').isVisible(), false);
    await challenge.click();
    assert.equal(await challenge.getAttribute('aria-expanded'), 'true');
    assert.ok(await challenger.getByLabel('Opponent username').isVisible());
    await challenger.getByLabel('Opponent username').fill('unknown-player');
    await challenger.getByRole('button', { name: 'Send challenge' }).click();
    await challenger.getByRole('alert').getByText('Choose another guitarist with a public profile.').waitFor();
    await challenger.getByLabel('Opponent username').fill('stringpilot');
    await challenger.getByRole('button', { name: 'Send challenge' }).click();
    await challenger.getByRole('heading', { name: matchup }).waitFor();
    await challenger.getByText('Pending', { exact: true }).waitFor();
    assert.equal(await challenger.getByLabel('Audio file').count(), 0);
    const battleUrl = challenger.url();

    await t.test('a profile photo replaces initials on the public battle list', async () => {
        await challenger.getByRole('link', { name: 'Battles', exact: true }).click();
        const row = challenger.getByRole('list', { name: 'All battles' }).getByRole('listitem')
            .filter({ has: challenger.getByRole('link', { name: matchup, exact: true }) });
        assert.ok(await row.getByText('RI', { exact: true }).isVisible(), 'The battle shows initials before upload');

        await row.getByRole('link', { name: '@riffmaker', exact: true }).click();
        await challenger.getByRole('link', { name: 'Manage profile', exact: true }).click();
        await challenger.getByRole('navigation', { name: 'Profile settings' }).getByRole('link', { name: 'Photo', exact: true }).click();
        await challenger.getByLabel('Profile photo', { exact: true }).setInputFiles('tests/Fixtures/avatar.png');
        await challenger.getByRole('button', { name: 'Save photo', exact: true }).click();
        const photo = challenger.getByRole('img', { name: 'Photo of @riffmaker', exact: true });
        await photo.waitFor();
        const url = await photo.getAttribute('src');

        await spectator.goto('/battles');
        const publicRow = spectator.getByRole('list', { name: 'All battles' }).getByRole('listitem')
            .filter({ has: spectator.getByRole('link', { name: matchup, exact: true }) });
        const publicPhoto = publicRow.getByRole('img', { name: 'Photo of @riffmaker', exact: true });
        await publicPhoto.waitFor();
        assert.equal(await publicPhoto.getAttribute('src'), url);
        assert.ok(await publicPhoto.evaluate(async (image) => {
            await image.decode();
            return image.naturalWidth > 0;
        }), 'A guest can load the avatar image');
        assert.equal(await publicRow.getByText('RI', { exact: true }).isVisible(), false);
    });
    await challenger.goto(battleUrl);

    await opponent.goto('/');
    await opponent.getByRole('link', { name: 'Sign in', exact: true }).click();
    await signIn(opponent, 'stringpilot');
    await opponent.getByRole('list', { name: 'All battles' }).getByRole('link', { name: matchup, exact: true }).click();
    await opponent.getByRole('button', { name: 'Accept challenge' }).click();
    await playerSides(opponent)[0].getByText('Up next · Round 1', { exact: true }).waitFor();
    assert.equal(await opponent.getByLabel('Audio file').count(), 0);

    await challenger.reload();
    await upload(challenger, 1);

    await spectator.goto(battleUrl);
    await playerSides(spectator)[1].getByText('Up next · Round 1', { exact: true }).waitFor();
    await play(spectator, 1);
    await spectator.getByRole('link', { name: 'Sign in to comment' }).click();
    await signIn(spectator, 'listener');
    assert.equal(spectator.url(), battleUrl);
    await spectator.getByLabel('Comment').fill(comment);
    const commentCreatedAt = Date.parse(await readFile(clock, 'utf8'));
    await spectator.getByRole('button', { name: 'Post comment' }).click();
    await spectator.getByText(comment, { exact: true }).waitFor();
    assert.equal(await spectator.getByRole('button', { name: 'Submit ballot' }).count(), 0);

    await t.test('the new comment displays its creation time', async () => {
        await assertCommentTimestamp(spectator, commentCreatedAt);
    });
    await writeFile(clock, new Date(commentCreatedAt + 3 * 60_000).toISOString());
    await spectator.reload();
    await spectator.getByText(comment, { exact: true }).waitFor();
    await t.test('the comment still displays its original creation time three minutes later', async () => {
        await assertCommentTimestamp(spectator, commentCreatedAt);
    });

    for (const [page, take] of [[opponent, 2], [challenger, 3], [opponent, 4]]) {
        await page.reload();
        await upload(page, take);
        await spectator.reload();
        await spectator.getByRole('button', { name: `Play take ${take}`, exact: true }).waitFor();
        assert.equal(spectator.url(), battleUrl);
    }
    const fourthTakeAt = Date.parse(await readFile(clock, 'utf8'));

    await spectator.getByText('Voting open', { exact: true }).waitFor();
    assert.ok(await spectator.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
    await challenger.reload();
    await t.test('desktop presents distinct player sides with VS between them', async () => {
        const [left, right] = playerSides(challenger);
        const versus = challenger.getByRole('main').getByText(/^vs\.?$/i);
        assert.ok(await left.isVisible(), 'The challenger has a visible, named side');
        assert.ok(await right.isVisible(), 'The opponent has a visible, named side');
        assert.ok(await versus.isVisible(), 'VS is visible between the player sides');
        await assertPageOrder([left, versus, right]);
    });
    await t.test('desktop pairs the challenger and opponent takes by round', async () => {
        await assertRoundPairing(challenger);
    });
    await t.test('the featured link and centered rows work on desktop and mobile', async () => {
        for (const page of [challenger, spectator]) {
            await page.getByRole('link', { name: 'GUIT4R battles', exact: true }).click();
            const featured = page.getByRole('region', { name: 'Featured battle' });
            const featuredLink = featured.getByRole('link', { name: matchup, exact: true });
            assert.equal(await featured.getByRole('link').count(), 3);
            assert.equal(await featured.getByText('Voting open', { exact: true }).count(), 1);

            const directory = page.getByRole('list', { name: 'All battles' });
            const rows = directory.getByRole('listitem');
            assert.equal(await rows.count(), 3);
            assert.ok(await directory.getByRole('link', { name: `${voterHandle} vs @stringpilot`, exact: true }).isVisible());
            assert.ok(await directory.getByRole('link', { name: `${voterHandle} vs @riffmaker`, exact: true }).isVisible());
            const votingRow = rows.filter({ has: page.getByRole('link', { name: matchup, exact: true }) });
            assert.ok(await votingRow.getByText('4/4 takes', { exact: true }).isVisible());
            assert.ok(await votingRow.getByText('1 comment', { exact: true }).isVisible());
            assert.ok(await votingRow.getByText('— votes', { exact: true }).isVisible());

            for (const row of await rows.all()) {
                const bounds = await row.boundingBox();
                const versus = await row.getByText('VS', { exact: true }).boundingBox();
                assert.ok(bounds && versus);
                assert.ok(Math.abs((bounds.x + bounds.width / 2) - (versus.x + versus.width / 2)) <= 1,
                    'VS stays at the midpoint of the full row');
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
                'Long handles and stats fit without horizontal scrolling');
            await featuredLink.click();
            assert.equal(page.url(), battleUrl);
        }
    });
    await t.test('the mobile battle directory fits and remains usable at narrow widths', async () => {
        for (const width of [320, 390]) {
            await spectator.setViewportSize({ width, height: 844 });
            await spectator.goto('/battles');
            assert.equal(await spectator.getByRole('link', { name: 'Battles', exact: true }).count(), 0);
            const directory = spectator.getByRole('list', { name: 'All battles', exact: true });
            assert.equal(await directory.getByRole('listitem').count(), 3);
            for (const row of await directory.getByRole('listitem').all()) {
                const bounds = await row.boundingBox();
                const versus = await row.getByText('VS', { exact: true }).boundingBox();
                assert.ok(Math.abs((bounds.x + bounds.width / 2) - (versus.x + versus.width / 2)) <= 1);
            }
            const challengeButton = spectator.getByRole('button', { name: 'Challenge a guitarist', exact: true });
            await challengeButton.click();
            await spectator.getByRole('link', { name: 'Sign in to challenge' }).waitFor();
            await challengeButton.click();
            await spectator.locator('summary').getByText('All battles', { exact: true }).click();
            const filters = spectator.getByRole('navigation', { name: 'Filter battles by status' });
            await filters.getByRole('link', { name: 'Pending', exact: true }).waitFor();
            assert.deepEqual(await spectator.evaluate(() => [window.innerWidth, document.documentElement.scrollWidth]), [width, width]);
            await filters.getByRole('link', { name: 'Voting open', exact: true }).click();
            const votingRow = spectator.getByRole('list', { name: 'Battles open for voting' })
                .getByRole('link', { name: matchup, exact: true });
            await votingRow.click();
            assert.equal(spectator.url(), battleUrl);
        }
    });
    // Keep the remaining battle checks independent of a homepage assertion failure.
    for (const page of [challenger, spectator]) {
        if (page.url() !== battleUrl) await page.goto(battleUrl);
    }
    await t.test('the ballot form discloses that the voter handle and scores become public', async () => {
        const voting = spectator.getByRole('region', { name: 'Score this battle' });
        const notice = voting.getByText(/(?=.*(?:handle|username))(?=.*scores)(?=.*public)(?=.*(?:closes?|ends?))/i);
        assert.ok(await notice.isVisible(), 'The voter sees the publication notice before submitting a ballot');
    });

    const categories = ['Precision', 'Rhythm', 'Phrasing', 'Originality', 'Response'];
    for (const [index, category] of categories.entries()) {
        await spectator.getByLabel(`${category} for @riffmaker`, { exact: true })
            .selectOption(String([4, 4, 4, 1, 1][index]));
        await spectator.getByLabel(`${category} for @stringpilot`, { exact: true })
            .selectOption(String([3, 3, 3, 3, 4][index]));
    }
    await spectator.getByRole('button', { name: 'Submit ballot' }).click();
    await spectator.getByText('Your ballot is recorded.', { exact: true }).waitFor();
    assert.equal(await spectator.getByRole('heading', { name: 'Battle result' }).count(), 0);

    await writeFile(clock, new Date(fourthTakeAt + 7 * 24 * 60 * 60_000 + 1000).toISOString());
    await spectator.reload();
    assert.equal(spectator.url(), battleUrl);
    await spectator.getByText('Voting closed', { exact: true }).waitFor();
    await spectator.getByRole('heading', { name: 'Battle result' }).waitFor();
    await spectator.getByText(/\b14 points\b/).waitFor();
    await spectator.getByText(/\b16 points\b/).waitFor();
    assert.equal(await spectator.getByRole('button', { name: 'Submit ballot' }).count(), 0);
    await spectator.getByText(comment, { exact: true }).waitFor();
    for (const take of [1, 2, 3, 4]) await play(spectator, take);

    await challenger.reload();
    await t.test('desktop shows both point totals and marks the winner on their side', async () => {
        const [left, right] = playerSides(challenger);
        const winner = /^(?:winner|@stringpilot wins)$/i;
        assert.ok(await left.getByText(/\b14 points\b/).isVisible(), 'The challenger sees 14 points on their side');
        assert.ok(await right.getByText(/\b16 points\b/).isVisible(), 'The opponent sees 16 points on their side');
        assert.ok(await right.getByText(winner).isVisible(), 'The winner is marked on the opponent side');
        assert.equal(await left.getByText(winner).count(), 0);
    });
    await t.test('on mobile each round plays in challenger then opponent order', async () => {
        const rounds = await assertRoundPairing(spectator);
        for (const [index, round] of rounds.entries()) {
            const takes = round.getByRole('article');
            const left = await takes.nth(0).boundingBox();
            const right = await takes.nth(1).boundingBox();
            assert.ok(left && right && left.x < right.x && Math.abs(left.y - right.y) <= 1,
                'Both takes share a row in player order');
            await play(spectator, index * 2 + 1, round);
            await play(spectator, index * 2 + 2, round);
        }
    });

    await spectator.getByRole('button', { name: 'Sign out', exact: true }).click();
    await spectator.getByRole('link', { name: 'Sign in', exact: true }).waitFor();
    await spectator.goto(battleUrl);
    await spectator.getByText('Voting closed', { exact: true }).waitFor();
    await t.test('a guest opens individual votes from the result and returns to the battle', async () => {
        assert.ok(await spectator.getByRole('heading', { name: 'Battle result' }).isVisible());
        const votes = spectator.getByRole('link', { name: 'View individual votes (1)', exact: true });
        const table = spectator.getByRole('table', { name: 'Voter scorecards' });
        assert.equal(await table.count(), 0, 'Individual scorecards are absent from the battle page');
        assert.equal(await spectator.getByRole('heading', { name: 'Voter scorecards' }).count(), 0);
        await votes.click();
        assert.equal(spectator.url(), `${battleUrl}/votes`);
        await spectator.getByRole('heading', { name: matchup, exact: true }).waitFor();
        await table.waitFor();
        assert.equal(await spectator.getByRole('table').count(), 1);
        const ballots = table.locator('tbody').getByRole('row');
        assert.equal(await ballots.count(), 1, 'There is one row for the one accepted ballot');
        const ballot = ballots.first();
        assert.equal(await ballot.getByRole('rowheader', { name: voterHandle, exact: true }).count(), 1);
        assert.deepEqual(await ballot.getByRole('cell').allTextContents(), [
            '4', '4', '4', '1', '1', '14', '3', '3', '3', '3', '4', '16',
        ]);
        assert.equal(await ballot.locator('th, td').count(), 13);
        const playerHeaders = table.locator('thead tr').first().getByRole('columnheader');
        assert.deepEqual((await playerHeaders.allTextContents()).map((text) => text.trim()), ['Voter', '@riffmaker', '@stringpilot']);
        assert.equal(await playerHeaders.nth(1).getAttribute('colspan'), '6');
        assert.equal(await playerHeaders.nth(2).getAttribute('colspan'), '6');

        const criteria = table.locator('thead tr').nth(1).getByRole('columnheader');
        assert.deepEqual(await criteria.evaluateAll((headers) => headers.map((header) => header.getAttribute('aria-label'))),
            ['Precision', 'Rhythm', 'Phrasing', 'Originality', 'Response', 'Total',
                'Precision', 'Rhythm', 'Phrasing', 'Originality', 'Response', 'Total']);

        const precision = table.getByRole('columnheader', { name: 'Precision', exact: true }).first();
        assert.ok(await precision.isVisible(), 'The abbreviated mobile label keeps its full accessible name');
        assert.notEqual((await precision.innerText()).trim(), 'Precision');

        const layout = await table.evaluate((element) => {
            const rect = element.getBoundingClientRect();
            const [voter, ...numericCells] = element.tBodies[0].rows[0].cells;
            const widths = numericCells.map((cell) => cell.getBoundingClientRect().width);
            return {
                viewport: window.innerWidth,
                fits: rect.left >= 0 && rect.right <= window.innerWidth
                    && document.documentElement.scrollWidth <= window.innerWidth,
                voterFits: voter.scrollWidth <= voter.clientWidth,
                numericWidthSpread: Math.max(...widths) - Math.min(...widths),
            };
        });
        assert.equal(layout.viewport, 390);
        assert.ok(layout.fits, 'The full table fits without horizontal scrolling');
        assert.ok(layout.voterFits, 'The long voter handle wraps within its column');
        assert.ok(layout.numericWidthSpread <= 1, 'The numeric columns have equal widths, allowing for rounding');

        await spectator.getByRole('link', { name: 'Back to battle', exact: true }).click();
        assert.equal(spectator.url(), battleUrl);
        assert.ok(await spectator.getByRole('heading', { name: 'Battle result' }).isVisible());
    });

    await t.test('a guitarist publishes profile details and a guest plays a standalone recording', async () => {
        const mobile = { baseURL: baseUrl, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true };
        const owner = await browser.newPage(mobile);
        const guest = await browser.newPage(mobile);
        owner.setDefaultTimeout(5000);
        guest.setDefaultTimeout(5000);

        const profile = `/guitarists/${voterHandle.slice(1)}`;
        const bio = 'I write fingerstyle arrangements and record them at home.\nThese recordings include both finished songs and works in progress.';
        const title = 'A long fingerstyle recording title for a late-night rehearsal in Bucharest';
        const description = 'Recorded live in a single take.';
        await owner.goto('/sign-in');
        await signIn(owner, 'listener');
        await owner.goto(profile);
        assert.equal(await owner.getByLabel('Bio').count(), 0);
        assert.equal(await owner.getByLabel('Audio file').count(), 0);
        await owner.getByRole('link', { name: 'Manage profile', exact: true }).click();
        const details = owner.getByRole('region', { name: 'Edit profile', exact: true });
        await details.getByLabel('Bio').fill(bio);
        await details.getByLabel('Location').fill('Bucharest, Romania');
        await details.getByLabel('External link').fill('https://example.test/music');
        await Promise.all([
            owner.waitForEvent('framenavigated', (frame) => frame === owner.mainFrame()),
            details.getByRole('button', { name: 'Save profile' }).click(),
        ]);

        assert.equal(await owner.getByLabel('Audio file').count(), 0);
        await owner.getByRole('navigation', { name: 'Profile settings' }).getByRole('link', { name: 'Recordings', exact: true }).click();
        const upload = owner.getByRole('region', { name: 'Upload recording' });
        await upload.getByLabel('Title').fill(title);
        await upload.getByLabel('Description').fill(description);
        await upload.getByLabel('Tuning').fill('Open D');
        await upload.getByLabel('Gear').fill('Acoustic guitar and a room mic');
        await upload.getByLabel('Audio file').setInputFiles({
            name: 'room-take.wav',
            mimeType: 'audio/wav',
            buffer: wav(5),
        });
        await upload.getByRole('button', { name: 'Publish recording' }).click();
        await owner.getByRole('heading', { name: title, exact: true }).waitFor();

        await guest.goto(profile);
        await guest.getByRole('heading', { name: voterHandle, exact: true }).waitFor();
        await guest.getByText('Bucharest, Romania', { exact: true }).waitFor();
        await guest.getByText('These recordings include both finished songs and works in progress.', { exact: false }).waitFor();
        await guest.getByRole('link', { name: 'https://example.test/music' }).waitFor();
        const recordings = guest.getByRole('region', { name: 'Recordings', exact: true });
        const recording = recordings.getByRole('listitem').filter({ has: guest.getByRole('heading', { name: title, exact: true }) });
        for (const value of [description, 'Open D', 'Acoustic guitar and a room mic']) {
            await recording.getByText(value, { exact: true }).waitFor();
        }
        assert.equal(await guest.getByRole('button', { name: 'Save profile' }).count(), 0);
        assert.ok(await guest.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
            'The long handle, bio, and recording title fit on mobile');

        const audio = recording.locator('audio[controls]');
        await audio.waitFor();
        await audio.evaluate(async (element) => {
            element.muted = true;
            await element.play();
        });
        await guest.waitForFunction(() => {
            const player = document.querySelector('audio[controls]');
            return player && !player.paused && player.currentTime > 0;
        });
    });

    await t.test('an email challenge invitation leads to signup and explicit acceptance', async () => {
        await challenger.goto('/battles');
        await challenger.getByRole('button', { name: 'Challenge a guitarist', exact: true }).click();
        await challenger.getByLabel('Opponent email').fill('invited-player@example.test');
        await challenger.getByRole('button', { name: 'Challenge by email', exact: true }).click();
        await challenger.getByText('Invitation sent.', { exact: true }).waitFor();

        const panel = challenger.getByRole('region', { name: 'Challenge a guitarist' });
        const link = panel.getByRole('link', { name: /\/sign-up\?invite=/ });
        assert.ok(await panel.getByRole('button', { name: 'Copy link', exact: true }).isVisible());
        const url = await link.getAttribute('href');
        assert.ok(url);

        const invited = await browser.newPage({ baseURL: baseUrl });
        invited.setDefaultTimeout(5000);
        await invited.goto(url);
        await invited.getByRole('heading', { name: 'Create your account', exact: true }).waitFor();
        assert.equal(await invited.getByLabel('Email address').inputValue(), 'invited-player@example.test');
        await invited.getByLabel('Username', { exact: true }).fill('invited-player');
        await invited.getByLabel('Password', { exact: true }).fill('Browser-test-password!');
        await invited.getByLabel('Confirm password', { exact: true }).fill('Browser-test-password!');
        await invited.getByRole('button', { name: 'Create account', exact: true }).click();
        await invited.getByRole('heading', { name: '@riffmaker vs @invited-player' }).waitFor();
        await invited.getByText('Pending', { exact: true }).waitFor();
        assert.equal(await invited.getByLabel('Audio file').count(), 0);

        await invited.getByRole('button', { name: 'Accept challenge' }).click();
        await playerSides(invited)[0].getByText('Up next · Round 1', { exact: true }).waitFor();
    });
});

async function assertCommentTimestamp(page, createdAt) {
    const discussion = page.getByRole('region', { name: 'Discussion' });
    const entry = discussion.getByRole('listitem').filter({ hasText: comment });
    const time = entry.locator('time[datetime]');
    assert.ok(await time.isVisible(), 'The posted comment has a visible time element with a datetime');
    assert.ok((await time.innerText()).trim(), 'The timestamp has a readable label');
    const timestamp = await time.getAttribute('datetime');
    assert.match(timestamp, /T.*(?:Z|[+-]\d{2}:\d{2})$/);
    assert.equal(Date.parse(timestamp), createdAt, 'The datetime matches the original comment creation time');
}

function playerSides(page) {
    return [
        page.getByRole('region', { name: /challenger.*@riffmaker/i }),
        page.getByRole('region', { name: /opponent.*@stringpilot/i }),
    ];
}

async function assertRoundPairing(page) {
    const rounds = [1, 2].map((number) => page.getByRole('region', { name: `Round ${number}`, exact: true }));
    for (const [index, round] of rounds.entries()) {
        assert.ok(await round.isVisible(), `Round ${index + 1} has a visible group`);
        const first = index * 2 + 1;
        const takes = round.getByRole('button', { name: /^Play take \d+$/ });
        assert.deepEqual((await takes.allTextContents()).map((text) => text.trim()), ['Play', 'Play']);
        assert.deepEqual(await takes.evaluateAll((buttons) => buttons.map((button) => button.getAttribute('aria-label'))),
            [`Play take ${first}`, `Play take ${first + 1}`]);
        for (const [offset, handle] of ['@riffmaker', '@stringpilot'].entries()) {
            const take = round.getByRole('article').filter({ has: page.getByText(handle, { exact: true }) });
            assert.ok(await take.getByRole('button', { name: `Play take ${first + offset}`, exact: true }).isVisible(),
                `Round ${index + 1} pairs the correct take with ${handle}`);
        }
    }
    await assertPageOrder(rounds);
    return rounds;
}

async function assertPageOrder(locators) {
    const nodes = await Promise.all(locators.map((locator) => locator.elementHandle()));
    assert.ok(await locators[0].page().evaluate((elements) => elements.slice(1).every((next, index) => {
        const previous = elements[index];
        return !previous.contains(next) && !next.contains(previous)
            && Boolean(previous.compareDocumentPosition(next) & Node.DOCUMENT_POSITION_FOLLOWING);
    }), nodes), 'The visible groups are separate and follow the expected reading order');
}

async function signIn(page, username) {
    await page.getByLabel('Email address').fill(`${username}@example.test`);
    await page.getByLabel('Password', { exact: true }).fill('Browser-test-password!');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await page.getByRole('button', { name: 'Sign out', exact: true }).waitFor();
}

async function upload(page, take) {
    await page.getByLabel('Audio file').setInputFiles({
        name: `take-${take}.wav`,
        mimeType: 'audio/wav',
        buffer: wav(take),
    });
    await page.getByRole('button', { name: 'Publish take' }).click();
    await page.getByRole('button', { name: `Play take ${take}`, exact: true }).waitFor();
}

async function play(page, take, scope = page) {
    const button = scope.getByRole('button', { name: `Play take ${take}`, exact: true });
    const audioId = await button.getAttribute('aria-controls');
    await button.click();
    await page.waitForFunction((id) => {
        const audio = document.getElementById(id);
        return audio && !audio.paused && audio.currentTime > 0;
    }, audioId, { timeout: 5000 });
    await scope.getByRole('button', { name: `Pause take ${take}`, exact: true }).click();
}

function wav(take) {
    const rate = 8000;
    const samples = rate * 4;
    const bytes = Buffer.alloc(44 + samples * 2);
    bytes.write('RIFF', 0);
    bytes.writeUInt32LE(bytes.length - 8, 4);
    bytes.write('WAVEfmt ', 8);
    bytes.writeUInt32LE(16, 16);
    bytes.writeUInt16LE(1, 20);
    bytes.writeUInt16LE(1, 22);
    bytes.writeUInt32LE(rate, 24);
    bytes.writeUInt32LE(rate * 2, 28);
    bytes.writeUInt16LE(2, 32);
    bytes.writeUInt16LE(16, 34);
    bytes.write('data', 36);
    bytes.writeUInt32LE(samples * 2, 40);
    for (let index = 0; index < samples; index++) {
        const sample = Math.sin(2 * Math.PI * (180 + take * 40) * index / rate) * 2400;
        bytes.writeInt16LE(Math.round(sample), 44 + index * 2);
    }
    return bytes;
}
