import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { mkdtemp, mkdir, rm, writeFile } from 'node:fs/promises';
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
    await challenger.getByLabel('Opponent username').fill('unknown-player');
    await challenger.getByRole('button', { name: 'Send challenge' }).click();
    await challenger.getByRole('alert').getByText('Choose another guitarist with a public profile.').waitFor();
    await challenger.getByLabel('Opponent username').fill('stringpilot');
    await challenger.getByRole('button', { name: 'Send challenge' }).click();
    await challenger.getByRole('heading', { name: matchup }).waitFor();
    await challenger.getByText('Pending', { exact: true }).waitFor();
    assert.equal(await challenger.getByLabel('Audio file').count(), 0);
    const battleUrl = challenger.url();

    await opponent.goto('/');
    await opponent.getByRole('link', { name: 'Sign in', exact: true }).click();
    await signIn(opponent, 'stringpilot');
    await opponent.getByRole('link', { name: matchup, exact: true }).click();
    await opponent.getByRole('button', { name: 'Accept challenge' }).click();
    await opponent.getByText('Next turn: @riffmaker · Round 1', { exact: true }).waitFor();
    assert.equal(await opponent.getByLabel('Audio file').count(), 0);

    await challenger.reload();
    await upload(challenger, 1);

    await spectator.goto(battleUrl);
    await spectator.getByText('Next turn: @stringpilot · Round 1', { exact: true }).waitFor();
    await play(spectator, 1);
    await spectator.getByRole('link', { name: 'Sign in to comment' }).click();
    await signIn(spectator, 'listener');
    assert.equal(spectator.url(), battleUrl);
    await spectator.getByLabel('Comment').fill(comment);
    await spectator.getByRole('button', { name: 'Post comment' }).click();
    await spectator.getByText(comment, { exact: true }).waitFor();
    assert.equal(await spectator.getByRole('button', { name: 'Submit ballot' }).count(), 0);

    for (const [page, take] of [[opponent, 2], [challenger, 3], [opponent, 4]]) {
        await page.reload();
        await upload(page, take);
        await spectator.reload();
        await spectator.getByRole('button', { name: `Play take ${take}`, exact: true }).waitFor();
        assert.equal(spectator.url(), battleUrl);
    }

    await spectator.getByText('Voting open', { exact: true }).waitFor();
    assert.ok(await spectator.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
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

    await writeFile(clock, '2030-01-08T12:00:01Z');
    await spectator.reload();
    assert.equal(spectator.url(), battleUrl);
    await spectator.getByText('Voting closed', { exact: true }).waitFor();
    await spectator.getByRole('heading', { name: 'Battle result' }).waitFor();
    await spectator.getByText('@stringpilot wins', { exact: true }).waitFor();
    await spectator.getByText('@riffmaker: 14 points', { exact: true }).waitFor();
    await spectator.getByText('@stringpilot: 16 points', { exact: true }).waitFor();
    assert.equal(await spectator.getByRole('button', { name: 'Submit ballot' }).count(), 0);
    await spectator.getByText(comment, { exact: true }).waitFor();
    for (const take of [1, 2, 3, 4]) await play(spectator, take);
});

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

async function play(page, take) {
    await page.getByRole('button', { name: `Play take ${take}`, exact: true }).click();
    await page.waitForFunction((number) => {
        const audio = document.getElementById(`take-audio-${number}`);
        return audio && !audio.paused && audio.currentTime > 0;
    }, take, { timeout: 5000 });
    await page.getByRole('button', { name: `Pause take ${take}`, exact: true }).click();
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
