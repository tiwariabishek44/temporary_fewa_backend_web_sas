/*
 * Browser web-push opt-in (FCM web) for the FewaOMS member portal.
 *
 * Reuses the existing FCM stack: on opt-in we request browser permission,
 * register the firebase-messaging-sw.js service worker (with the tenant's
 * public web config passed via query string), obtain a web FCM token, and POST
 * it to the web route POST /dashboard/web-push/token (session cookie + CSRF) —
 * which writes to the SAME device_tokens table the mobile app uses, so the
 * server PushNotifier delivers to the browser with no duplicated FCM auth.
 *
 * Vanilla JS, no Alpine. Self-initialises on DOMContentLoaded. The Firebase web
 * SDK is dynamically imported from the gstatic CDN only on first opt-in, so it
 * never bloats the main bundle and an unconfigured tenant ships nothing extra.
 *
 * Config is injected by the dashboard layout as window.__FEWA_WEBPUSH__:
 *   { config: {apiKey, authDomain, projectId, messagingSenderId, appId, vapidKey},
 *     storeUrl, csrf, strings: {...} }
 * When config is absent / incomplete the control hides and this is a no-op.
 */

const FIREBASE_VERSION = '10.12.2';

function cfg() {
    return window.__FEWA_WEBPUSH__ || null;
}

function isConfigured(c) {
    return !!(c && c.config && c.config.apiKey && c.config.appId
        && c.config.projectId && c.config.messagingSenderId && c.config.vapidKey);
}

function supported() {
    return ('serviceWorker' in navigator)
        && ('Notification' in window)
        && ('PushManager' in window);
}

function toast(type, message) {
    // Reuse the portal toast manager (app.js dispatches a 'notify' window event).
    window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
}

function setButtonState(btn, state, strings) {
    if (!btn) return;
    const label = btn.querySelector('[data-webpush-label]') || btn;
    btn.dataset.state = state;
    switch (state) {
        case 'enabled':
            label.textContent = strings.enabled;
            btn.disabled = true;
            btn.classList.add('opacity-60', 'cursor-default');
            break;
        case 'blocked':
            label.textContent = strings.blocked;
            btn.disabled = true;
            break;
        case 'unsupported':
            label.textContent = strings.unsupported;
            btn.disabled = true;
            break;
        case 'enabling':
            label.textContent = strings.enabling;
            btn.disabled = true;
            break;
        default:
            label.textContent = strings.enable;
            btn.disabled = false;
            btn.classList.remove('opacity-60', 'cursor-default');
    }
}

async function getWebToken(c) {
    // Dynamically import the modular Firebase web SDK from the CDN.
    const appMod = await import(
        /* @vite-ignore */ `https://www.gstatic.com/firebasejs/${FIREBASE_VERSION}/firebase-app.js`
    );
    const msgMod = await import(
        /* @vite-ignore */ `https://www.gstatic.com/firebasejs/${FIREBASE_VERSION}/firebase-messaging.js`
    );

    const app = appMod.initializeApp({
        apiKey: c.config.apiKey,
        authDomain: c.config.authDomain,
        projectId: c.config.projectId,
        messagingSenderId: c.config.messagingSenderId,
        appId: c.config.appId,
    });

    // Register the background SW, passing the tenant's public config as query
    // params so the static worker can boot the right Firebase project.
    const swParams = new URLSearchParams({
        apiKey: c.config.apiKey,
        authDomain: c.config.authDomain,
        projectId: c.config.projectId,
        messagingSenderId: c.config.messagingSenderId,
        appId: c.config.appId,
    });
    const registration = await navigator.serviceWorker.register(
        `/firebase-messaging-sw.js?${swParams.toString()}`,
        { scope: '/' }
    );

    const messaging = msgMod.getMessaging(app);

    // Foreground messages: surface as a portal toast.
    msgMod.onMessage(messaging, (payload) => {
        const n = (payload && (payload.notification || payload.data)) || {};
        if (n.title || n.body) {
            toast('info', [n.title, n.body].filter(Boolean).join(' — '));
        }
    });

    return msgMod.getToken(messaging, {
        vapidKey: c.config.vapidKey,
        serviceWorkerRegistration: registration,
    });
}

async function registerToken(c, token) {
    const res = await fetch(c.storeUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': c.csrf,
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ token, subscribed: true }),
    });
    if (!res.ok) {
        throw new Error('Token registration failed: ' + res.status);
    }
    return res.json();
}

async function enable(btn, c) {
    setButtonState(btn, 'enabling', c.strings);
    try {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            toast('warning', c.strings.toast_denied);
            setButtonState(btn, permission === 'denied' ? 'blocked' : 'default', c.strings);
            return;
        }

        const token = await getWebToken(c);
        if (!token) {
            throw new Error('No FCM token returned.');
        }

        await registerToken(c, token);
        try { localStorage.setItem('fewa-webpush-enabled', '1'); } catch (e) { /* ignore */ }
        toast('success', c.strings.toast_enabled);
        setButtonState(btn, 'enabled', c.strings);
    } catch (e) {
        toast('error', c.strings.toast_error);
        setButtonState(btn, 'default', c.strings);
    }
}

function init() {
    const c = cfg();
    const btn = document.querySelector('[data-webpush-enable]');
    if (!btn) return;

    // No config -> hide the control entirely (graceful degradation).
    if (!isConfigured(c)) {
        btn.classList.add('hidden');
        return;
    }

    if (!supported()) {
        setButtonState(btn, 'unsupported', c.strings);
        return;
    }

    // Reflect current permission state.
    if (Notification.permission === 'granted') {
        // Already granted: re-sync the token quietly (covers token rotation /
        // a new device) without prompting, then mark enabled.
        setButtonState(btn, 'enabled', c.strings);
        getWebToken(c)
            .then((token) => token && registerToken(c, token))
            .catch(() => { /* silent — non-fatal background refresh */ });
    } else if (Notification.permission === 'denied') {
        setButtonState(btn, 'blocked', c.strings);
    } else {
        setButtonState(btn, 'default', c.strings);
    }

    btn.addEventListener('click', () => enable(btn, c));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
