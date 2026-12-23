import './posthog.js';

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('form[data-submit]')) return;

    event.preventDefault();
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;

    const mode = form.dataset.submit;
    const opponentPicker = form.querySelector('[data-opponent-picker]');
    if (mode === 'challenge' && opponentPicker) {
        const search = opponentPicker.querySelector('[data-opponent-search]');
        const selectedUsername = opponentPicker.querySelector('[data-opponent-value]');
        if (!selectedUsername.value) {
            search.setCustomValidity('Choose a guitarist from the search results.');
            search.reportValidity();
            return;
        }
    }
    const endpoint = event.submitter?.getAttribute('formaction') ?? form.action;
    const errorBox = form.querySelector('[data-errors]');
    const buttons = [...form.querySelectorAll('button[type="submit"]')];
    const headers = { Accept: 'application/json' };
    let body = new FormData(form);

    if (mode === 'ballot') {
        const skills = {};
        for (const input of form.querySelectorAll('[data-skill]')) {
            skills[input.dataset.skill] ??= {};
            skills[input.dataset.skill][input.dataset.guitarist] = Number(input.value);
        }
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-TOKEN'] = body.get('_token');
        body = JSON.stringify({ skills });
    }

    if (errorBox) errorBox.hidden = true;
    form.querySelectorAll('[aria-invalid]').forEach((input) => input.removeAttribute('aria-invalid'));
    buttons.forEach((button) => button.disabled = true);

    try {
        const response = await fetch(endpoint, { method: 'POST', headers, body });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const errors = payload.errors ?? {};
            const messages = Object.values(errors).flat();
            const fallback = response.status === 413 ? 'This audio file exceeds the server upload limit.' : 'The request could not be completed.';
            for (const name of Object.keys(errors)) {
                form.elements.namedItem(name)?.setAttribute('aria-invalid', 'true');
            }
            showErrors(errorBox, messages.length ? messages : [payload.message ?? fallback], form);
            return;
        }

        if (payload.data?.invitation_url) {
            const share = form.querySelector('[data-share-link]');
            const link = share.querySelector('[data-share-url]');
            link.href = payload.data.invitation_url;
            link.textContent = payload.data.invitation_url;
            share.hidden = false;
            setShareStatus(share, payload.data.mail_sent ? 'Invitation sent.' : 'Invitation saved. Email could not be sent.');
        } else if (mode === 'profile') {
            window.location.assign(payload.data.battle_url ?? '/' + encodeURIComponent(payload.data.username));
        } else if (mode === 'challenge') {
            window.location.assign(payload.data.battle_url ?? '/battles/' + payload.data.id);
        } else {
            window.location.reload();
        }
    } catch {
        showErrors(errorBox, ['The request could not be completed. Try again.'], form);
    } finally {
        buttons.forEach((button) => button.disabled = false);
    }
});

const mobileMenu = document.querySelector('[data-mobile-menu]');

if (mobileMenu) {
    const menuSummary = mobileMenu.querySelector('summary');
    const menuPanel = mobileMenu.querySelector('[role="dialog"]');

    mobileMenu.addEventListener('toggle', () => {
        document.body.classList.toggle('mobile-menu-open', mobileMenu.open);
        if (mobileMenu.open) {
            menuPanel.querySelector('[data-close-mobile-menu]:not(.mobile-menu-backdrop)')?.focus();
        } else {
            menuSummary.focus();
        }
    });

    mobileMenu.querySelectorAll('[data-close-mobile-menu]').forEach((button) => {
        button.addEventListener('click', () => { mobileMenu.open = false; });
    });

    document.addEventListener('keydown', (event) => {
        if (!mobileMenu.open) return;
        if (event.key === 'Escape') {
            mobileMenu.open = false;
            return;
        }
        if (event.key !== 'Tab') return;

        const focusable = [...menuPanel.querySelectorAll('a[href], button:not([disabled])')];
        const first = focusable[0];
        const last = focusable.at(-1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
}

for (const picker of document.querySelectorAll('[data-opponent-picker]')) {
    const search = picker.querySelector('[data-opponent-search]');
    const value = picker.querySelector('[data-opponent-value]');
    const options = picker.querySelector('[data-opponent-options]');
    const status = picker.querySelector('[data-opponent-status]');
    let activeIndex = -1;
    let debounce;
    let controller;

    const closeOptions = () => {
        options.hidden = true;
        search.setAttribute('aria-expanded', 'false');
        search.removeAttribute('aria-activedescendant');
        activeIndex = -1;
    };

    const selectOption = (option) => {
        search.value = option.dataset.username;
        value.value = option.dataset.username;
        search.setCustomValidity('');
        status.textContent = `Selected @${option.dataset.username}`;
        closeOptions();
    };

    const renderOptions = (guitarists) => {
        options.replaceChildren();
        activeIndex = -1;

        for (const [index, guitarist] of guitarists.entries()) {
            const option = document.createElement('button');
            option.type = 'button';
            option.id = `opponent-option-${index}`;
            option.className = 'opponent-option';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.dataset.username = guitarist.username;

            const avatar = document.createElement('span');
            avatar.className = 'opponent-option-avatar';
            if (guitarist.avatar_url) {
                const image = document.createElement('img');
                image.src = guitarist.avatar_url;
                image.alt = '';
                image.addEventListener('error', () => {
                    image.remove();
                    avatar.textContent = guitarist.initials;
                }, { once: true });
                avatar.append(image);
            } else {
                avatar.textContent = guitarist.initials;
            }

            const username = document.createElement('span');
            username.textContent = `@${guitarist.username}`;
            option.append(avatar, username);
            if (guitarist.active_recently) {
                const activity = document.createElement('span');
                activity.className = 'opponent-option-activity';
                activity.textContent = 'Active recently';
                option.append(activity);
            }
            option.addEventListener('click', () => selectOption(option));
            options.append(option);
        }

        options.hidden = guitarists.length === 0;
        search.setAttribute('aria-expanded', String(guitarists.length > 0));
        status.textContent = guitarists.length ? 'Choose a guitarist from the results.' : 'No guitarists found. Try another username.';
    };

    search.addEventListener('input', () => {
        value.value = '';
        search.setCustomValidity('');
        const query = search.value.trim();
        clearTimeout(debounce);
        controller?.abort();

        if (!query) {
            options.replaceChildren();
            closeOptions();
            status.textContent = 'Type a username and choose a guitarist from the results.';
            return;
        }

        status.textContent = 'Searching…';
        debounce = setTimeout(async () => {
            controller = new AbortController();
            const url = new URL(picker.dataset.searchUrl, window.location.origin);
            url.searchParams.set('q', query);
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error('Search failed');
                const payload = await response.json();
                if (search.value.trim() === query) renderOptions(payload.data ?? []);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    options.replaceChildren();
                    closeOptions();
                    status.textContent = 'Could not search guitarists. Try again.';
                }
            }
        }, 180);
    });

    search.addEventListener('keydown', (event) => {
        const choices = [...options.querySelectorAll('[role="option"]')];
        if (event.key === 'Escape') {
            closeOptions();
            return;
        }
        if (!choices.length || !['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
        if (event.key === 'Enter' && activeIndex >= 0) {
            event.preventDefault();
            selectOption(choices[activeIndex]);
            return;
        }
        if (event.key === 'Enter') return;
        event.preventDefault();
        activeIndex = event.key === 'ArrowDown'
            ? (activeIndex + 1) % choices.length
            : (activeIndex - 1 + choices.length) % choices.length;
        choices.forEach((choice, index) => choice.setAttribute('aria-selected', String(index === activeIndex)));
        search.setAttribute('aria-activedescendant', choices[activeIndex].id);
    });

    search.addEventListener('blur', () => setTimeout(closeOptions, 120));
}

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-link]');
    if (!button) return;

    const share = button.closest('[data-share-link]');
    const url = share.querySelector('[data-share-url]').href;
    try {
        await navigator.clipboard.writeText(url);
        setShareStatus(share, 'Link copied.');
    } catch {
        const field = document.createElement('textarea');
        field.className = 'sr-only';
        field.value = url;
        field.readOnly = true;
        share.append(field);
        field.select();
        const copied = document.execCommand('copy');
        field.remove();
        button.focus();
        setShareStatus(share, copied ? 'Link copied.' : 'Copy the address from the link above.');
    }
});

function setShareStatus(share, message) {
    const status = share.querySelector('[data-share-status]');
    status.textContent = message;
    status.hidden = false;
}

function showErrors(box, messages, form = null) {
    if (!box) {
        box = document.createElement('div');
        box.className = 'form-errors';
        box.setAttribute('role', 'alert');
        box.tabIndex = -1;
        form?.prepend(box);
    }
    const list = document.createElement('ul');
    for (const message of messages) {
        const item = document.createElement('li');
        item.textContent = message;
        list.append(item);
    }
    box.replaceChildren(list);
    box.hidden = false;
    box.focus();
}

const players = [...document.querySelectorAll('[data-play]')].map((button) => ({
    button,
    audio: document.getElementById(button.getAttribute('aria-controls')),
    label: button.dataset.playLabel ?? `take ${button.dataset.play}`,
    group: button.dataset.playGroup ?? 'battle-takes',
    error: button.closest('.take, .backing-track-card, .battle-backing-track')?.querySelector('.audio-error'),
}));

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
const countedAudioPlays = new WeakSet();
const countAudioPlay = (audio) => {
    if (!audio.dataset.playUrl || !csrfToken || countedAudioPlays.has(audio)) return;

    countedAudioPlays.add(audio);
    fetch(audio.dataset.playUrl, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken },
        keepalive: true,
    }).catch(() => {});
};

for (const audio of document.querySelectorAll('audio[data-play-url]')) {
    audio.addEventListener('ended', () => countedAudioPlays.delete(audio));
    audio.addEventListener('playing', () => countAudioPlay(audio));
}

for (const player of players) {
    const { audio, button, label, error } = player;
    const updateLabel = () => {
        const action = audio.paused ? 'Play' : 'Pause';
        button.textContent = button.hasAttribute('data-play-action-label') ? `${action} ${label}` : action;
        button.setAttribute('aria-label', `${action} ${label}`);
    };

    for (const name of ['play', 'pause', 'ended']) audio.addEventListener(name, updateLabel);
    button.addEventListener('click', async () => {
        if (error) error.hidden = true;
        if (!audio.paused) {
            audio.pause();
            return;
        }

        for (const other of players) {
            if (other !== player && other.group === player.group) other.audio.pause();
        }
        try {
            await audio.play();
            countAudioPlay(audio);
        } catch {
            if (audio.error && error) {
                error.textContent = 'This audio could not be played.';
                error.hidden = false;
            }
        }
        updateLabel();
    });
}

for (const image of document.querySelectorAll('[data-avatar-image]')) {
    const showInitials = () => {
        image.hidden = true;
        image.nextElementSibling.hidden = false;
    };

    image.addEventListener('error', showInitials);
    if (image.complete && !image.naturalWidth) showInitials();
}
