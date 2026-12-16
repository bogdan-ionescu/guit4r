import './posthog.js';

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('form[data-submit]')) return;

    event.preventDefault();
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;

    const mode = form.dataset.submit;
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
            window.location.assign(payload.data.battle_url ?? '/guitarists/' + encodeURIComponent(payload.data.username));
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
    number: button.dataset.play,
    error: button.closest('.take').querySelector('.audio-error'),
}));

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

for (const audio of document.querySelectorAll('audio[data-play-url]')) {
    let playCounted = false;
    audio.addEventListener('ended', () => { playCounted = false; });
    audio.addEventListener('playing', () => {
        if (playCounted || !csrfToken) return;

        playCounted = true;
        fetch(audio.dataset.playUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            keepalive: true,
        }).catch(() => {});
    });
}

for (const player of players) {
    const { audio, button, number, error } = player;
    const updateLabel = () => {
        const action = audio.paused ? 'Play' : 'Pause';
        button.textContent = action;
        button.setAttribute('aria-label', `${action} take ${number}`);
    };

    for (const name of ['play', 'pause', 'ended']) audio.addEventListener(name, updateLabel);
    button.addEventListener('click', async () => {
        error.hidden = true;
        if (!audio.paused) {
            audio.pause();
            return;
        }

        for (const other of players) {
            if (other !== player) other.audio.pause();
        }
        try {
            await audio.play();
        } catch {
            if (audio.error) {
                error.textContent = 'This take could not be played.';
                error.hidden = false;
            }
        }
        updateLabel();
    });
}

const challengeToggle = document.querySelector('[data-challenge-toggle]');

if (challengeToggle) {
    const panel = document.getElementById(challengeToggle.getAttribute('aria-controls'));

    challengeToggle.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        challengeToggle.setAttribute('aria-expanded', String(!panel.hidden));
        if (!panel.hidden) {
            panel.querySelector('input:not([type="hidden"]), a')?.focus();
        }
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
