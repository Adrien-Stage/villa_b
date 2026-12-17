/**
 * Persistance du contexte et des saisies en cours par utilisateur.
 *
 * - Mémorise la page active et les brouillons de formulaires modifiés afin de
 *   restaurer exactement le travail en cours après une mise en veille (inactivité,
 *   expiration serveur, 401/419).
 * - Clôture et efface intégralement les données locales lorsqu'une déconnexion
 *   explicite (bouton « Se déconnecter ») est confirmée côté serveur.
 */

const PREFIX = 'wetchah:work:';
const PENDING_STANDBY_LAST_KEY = `${PREFIX}pending-standby-last`;
const RESET_COOKIE_NAME = 'wetchah_work_reset';
const MAX_DRAFT_PAGES = 12;

const EXCLUDED_INPUT_NAMES = new Set([
    '_token',
    '_method',
    'standby_resume_url',
    'standby_user_id',
]);

const EXCLUDED_PATH_PREFIXES = [
    '/login',
    '/logout',
    '/veille',
    '/register',
    '/forgot-password',
    '/reset-password',
    '/confirm-password',
    '/verify-email',
    '/password',
    '/up',
    '/assistance/',
];

const adapters = new Map();
let restoredAdaptersPayload = null;
let baselineSnapshots = new WeakMap();
let initializedUserId = null;
let hasShownRestoreToast = false;
let saveTimer = null;

function readJson(key) {
    try {
        const raw = localStorage.getItem(key);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

function writeJson(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Ignorer silencieusement si le stockage local est indisponible ou plein.
    }
}

function removeKey(key) {
    try {
        localStorage.removeItem(key);
    } catch {
        // Ignorer.
    }
}

function draftsKey(userId) {
    return `${PREFIX}drafts:${userId}`;
}

function pendingSubmitKey(userId) {
    return `${PREFIX}pending-submit:${userId}`;
}

function getPageKey() {
    return window.location.pathname + window.location.search;
}

function getRelativeUrl() {
    return window.location.pathname + window.location.search + window.location.hash;
}

function isExcludedPath(pathname) {
    if (!pathname || pathname === '/') {
        return true;
    }
    return EXCLUDED_PATH_PREFIXES.some((prefix) => pathname.startsWith(prefix));
}

function getMetaContent(name) {
    return document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || '';
}

function clearUserWork(userId) {
    const uid = userId ? String(userId).trim() : '';
    if (!uid || uid === '0') {
        try {
            Object.keys(localStorage)
                .filter((k) => k.startsWith(PREFIX))
                .forEach((k) => localStorage.removeItem(k));
        } catch {
            // Ignorer.
        }
        return;
    }

    removeKey(draftsKey(uid));
    removeKey(pendingSubmitKey(uid));
    removeKey(`${PREFIX}last-page:${uid}`);

    const pending = readJson(PENDING_STANDBY_LAST_KEY);
    if (!pending || String(pending.userId) === uid) {
        removeKey(PENDING_STANDBY_LAST_KEY);
    }
}

function consumeResetCookie() {
    const pattern = new RegExp(`(?:^|;\\s*)${RESET_COOKIE_NAME}=([^;]*)`);
    const match = document.cookie.match(pattern);
    if (!match) {
        return false;
    }

    const userId = decodeURIComponent(match[1] || '');
    clearUserWork(userId);
    document.cookie = `${RESET_COOKIE_NAME}=; Max-Age=0; path=/; SameSite=Lax`;
    return true;
}

function isTrackableForm(form) {
    if (!form || form.hasAttribute('data-no-draft') || form.closest('[data-no-draft]')) {
        return false;
    }
    const action = (form.getAttribute('action') || '').trim();
    if (
        action.endsWith('/logout')
        || action.includes('/logout?')
        || action.endsWith('/cash-register/resume')
        || action.includes('/cash-register/resume?')
    ) {
        return false;
    }
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    if (method === 'GET' && !form.hasAttribute('data-draft-include')) {
        return false;
    }
    return true;
}

function formIdentifier(form, index) {
    if (form.id) {
        return `id:${form.id}`;
    }
    const action = form.getAttribute('action') || '';
    return `idx:${index}:${action}`;
}

function isEligibleField(el) {
    if (!el || el.disabled) {
        return false;
    }
    if (el.hasAttribute('data-no-draft') || el.closest('[data-no-draft]')) {
        return false;
    }

    const tag = el.tagName;
    if (tag !== 'INPUT' && tag !== 'SELECT' && tag !== 'TEXTAREA') {
        return false;
    }

    const name = el.getAttribute('name') || '';
    if (EXCLUDED_INPUT_NAMES.has(name)) {
        return false;
    }

    const autocomplete = (el.getAttribute('autocomplete') || '').toLowerCase();
    if (autocomplete.includes('password') || autocomplete === 'one-time-code') {
        return false;
    }

    if (tag === 'INPUT') {
        const type = (el.type || 'text').toLowerCase();
        if (['password', 'file', 'submit', 'button', 'reset', 'image'].includes(type)) {
            return false;
        }
    }

    return true;
}

function fieldKey(el, sameNameIndex, formIndex) {
    if (el.id) {
        return `id:${el.id}`;
    }
    const name = el.getAttribute('name');
    if (name) {
        const type = el.tagName === 'INPUT' ? (el.type || 'text').toLowerCase() : el.tagName.toLowerCase();
        if (type === 'radio') {
            return `radio:${name}`;
        }
        return `name:${name}#${sameNameIndex}`;
    }
    return `pos:${formIndex}`;
}

function readFieldValue(el) {
    const tag = el.tagName;
    if (tag === 'INPUT') {
        const type = (el.type || 'text').toLowerCase();
        if (type === 'checkbox') {
            return { kind: 'checkbox', checked: Boolean(el.checked) };
        }
        if (type === 'radio') {
            return { kind: 'radio', checked: Boolean(el.checked), value: el.value };
        }
        return { kind: 'value', value: el.value, hidden: type === 'hidden' };
    }
    if (tag === 'SELECT' && el.multiple) {
        return {
            kind: 'select-multiple',
            values: Array.from(el.selectedOptions).map((opt) => opt.value),
        };
    }
    return { kind: 'value', value: el.value, hidden: false };
}

function valuesEqual(a, b) {
    return JSON.stringify(a) === JSON.stringify(b);
}

function collectFormFields(form) {
    const fields = {};
    const nameCounters = {};
    const elements = Array.from(form.elements || []);

    elements.forEach((el, posIdx) => {
        if (!isEligibleField(el)) {
            return;
        }
        const name = el.getAttribute('name') || '';
        const type = el.tagName === 'INPUT' ? (el.type || 'text').toLowerCase() : '';

        if (type === 'radio') {
            const key = fieldKey(el, 0, posIdx);
            if (!(key in fields)) {
                fields[key] = { kind: 'radio', value: el.checked ? el.value : null };
            } else if (el.checked) {
                fields[key] = { kind: 'radio', value: el.value };
            }
            return;
        }

        const idx = nameCounters[name] ?? 0;
        nameCounters[name] = idx + 1;
        const key = fieldKey(el, idx, posIdx);
        fields[key] = readFieldValue(el);
    });

    return fields;
}

function captureBaselines() {
    baselineSnapshots = new WeakMap();
    Array.from(document.forms).forEach((form) => {
        if (isTrackableForm(form)) {
            baselineSnapshots.set(form, collectFormFields(form));
        }
    });
}

function captureAdapters() {
    const state = {};
    adapters.forEach((adapter, key) => {
        if (typeof adapter?.capture !== 'function') {
            return;
        }
        try {
            const captured = adapter.capture();
            if (captured !== null && captured !== undefined) {
                state[key] = captured;
            }
        } catch {
            // Ne jamais bloquer les autres captures.
        }
    });
    return state;
}

function saveCurrentPageDraft(userId) {
    if (!userId || isExcludedPath(window.location.pathname)) {
        return;
    }

    const pageKey = getPageKey();
    const allDrafts = readJson(draftsKey(userId)) || {};
    const formsPayload = {};

    Array.from(document.forms).forEach((form, index) => {
        if (!isTrackableForm(form)) {
            return;
        }
        const baseline = baselineSnapshots.get(form) || {};
        const current = collectFormFields(form);
        const changedFields = {};

        Object.entries(current).forEach(([key, currentVal]) => {
            const baseVal = baseline[key];
            if (currentVal?.hidden && valuesEqual(currentVal, baseVal)) {
                return;
            }
            if (!baseVal || !valuesEqual(currentVal, baseVal)) {
                changedFields[key] = currentVal;
            }
        });

        if (Object.keys(changedFields).length > 0) {
            formsPayload[formIdentifier(form, index)] = changedFields;
        }
    });

    const adapterPayload = captureAdapters();
    const hasForms = Object.keys(formsPayload).length > 0;
    const hasAdapters = Object.keys(adapterPayload).length > 0;

    if (!hasForms && !hasAdapters) {
        if (allDrafts[pageKey]) {
            delete allDrafts[pageKey];
            writeJson(draftsKey(userId), allDrafts);
        }
        return;
    }

    allDrafts[pageKey] = {
        savedAt: Date.now(),
        scrollY: Math.round(window.scrollY || 0),
        forms: formsPayload,
        adapters: adapterPayload,
    };

    // Garder au maximum les N pages les plus récentes pour respecter le quota localStorage
    const sortedEntries = Object.entries(allDrafts)
        .sort(([, a], [, b]) => (b?.savedAt || 0) - (a?.savedAt || 0))
        .slice(0, MAX_DRAFT_PAGES);

    writeJson(draftsKey(userId), Object.fromEntries(sortedEntries));
}

function applyFieldValue(el, saved) {
    if (!saved) return false;
    const tag = el.tagName;

    if (tag === 'INPUT') {
        const type = (el.type || 'text').toLowerCase();
        if (type === 'checkbox' && saved.kind === 'checkbox') {
            if (el.checked === Boolean(saved.checked)) return false;
            el.checked = Boolean(saved.checked);
            el.dispatchEvent(new Event('change', { bubbles: true }));
            return true;
        }
        if (type === 'radio' && saved.kind === 'radio') {
            const shouldCheck = saved.value !== null && el.value === saved.value;
            if (el.checked === shouldCheck) return false;
            el.checked = shouldCheck;
            if (shouldCheck) {
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
            return shouldCheck;
        }
        if (saved.kind === 'value' && el.value !== saved.value) {
            el.value = saved.value ?? '';
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            return true;
        }
        return false;
    }

    if (tag === 'SELECT' && el.multiple && saved.kind === 'select-multiple') {
        const expected = new Set(saved.values || []);
        let changed = false;
        Array.from(el.options).forEach((opt) => {
            const nextSelected = expected.has(opt.value);
            if (opt.selected !== nextSelected) {
                opt.selected = nextSelected;
                changed = true;
            }
        });
        if (changed) {
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return changed;
    }

    if ((tag === 'SELECT' || tag === 'TEXTAREA') && saved.kind === 'value') {
        const nextValue = saved.value ?? '';
        if (el.value !== nextValue) {
            el.value = nextValue;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            return true;
        }
    }

    return false;
}

function restoreCurrentPageDraft(userId) {
    if (!userId || isExcludedPath(window.location.pathname)) {
        return;
    }

    const pageKey = getPageKey();
    const allDrafts = readJson(draftsKey(userId)) || {};
    const draft = allDrafts[pageKey];
    if (!draft) {
        return;
    }

    let restoredCount = 0;

    if (draft.forms) {
        Array.from(document.forms).forEach((form, index) => {
            if (!isTrackableForm(form)) return;
            const fid = formIdentifier(form, index);
            const savedFields = draft.forms[fid];
            if (!savedFields) return;

            const nameCounters = {};
            Array.from(form.elements || []).forEach((el, posIdx) => {
                if (!isEligibleField(el)) return;
                const name = el.getAttribute('name') || '';
                const type = el.tagName === 'INPUT' ? (el.type || 'text').toLowerCase() : '';

                if (type === 'radio') {
                    const key = fieldKey(el, 0, posIdx);
                    if (key in savedFields && applyFieldValue(el, savedFields[key])) {
                        restoredCount++;
                    }
                    return;
                }

                const idx = nameCounters[name] ?? 0;
                nameCounters[name] = idx + 1;
                const key = fieldKey(el, idx, posIdx);
                if (key in savedFields && applyFieldValue(el, savedFields[key])) {
                    restoredCount++;
                }
            });
        });
    }

    if (draft.adapters && typeof draft.adapters === 'object') {
        restoredAdaptersPayload = draft.adapters;
        adapters.forEach((adapter, key) => {
            if (key in draft.adapters && typeof adapter?.restore === 'function') {
                try {
                    if (adapter.restore(draft.adapters[key])) {
                        restoredCount++;
                    }
                } catch {
                    // Ignorer si un widget ne peut plus être restauré.
                }
            }
        });
    }

    if (typeof draft.scrollY === 'number' && draft.scrollY > 40) {
        window.requestAnimationFrame(() => window.scrollTo({ top: draft.scrollY, behavior: 'auto' }));
    }

    if (restoredCount > 0 && !hasShownRestoreToast && window.toast?.info) {
        hasShownRestoreToast = true;
        window.toast.info('Travail en cours restauré', 'Vos saisies non enregistrées ont été rétablies.');
    }
}

function recordActivePage(userId) {
    if (!userId || isExcludedPath(window.location.pathname)) {
        return;
    }
    const payload = {
        userId: String(userId),
        url: getRelativeUrl(),
        updatedAt: Date.now(),
    };
    writeJson(`${PREFIX}last-page:${userId}`, payload);
    writeJson(PENDING_STANDBY_LAST_KEY, payload);
}

function reconcilePendingSubmit(userId) {
    const pending = readJson(pendingSubmitKey(userId));
    if (!pending) {
        return;
    }

    const pageKey = getPageKey();
    const hasFlashSuccess = getMetaContent('wetchah-flash-success') === '1';
    const hasValidationErrors = getMetaContent('wetchah-validation-errors') === '1';

    if (pending.pageKey !== pageKey || hasFlashSuccess || hasValidationErrors) {
        const allDrafts = readJson(draftsKey(userId)) || {};
        if (allDrafts[pending.pageKey]) {
            if (pending.formKey && allDrafts[pending.pageKey].forms?.[pending.formKey]) {
                delete allDrafts[pending.pageKey].forms[pending.formKey];
            }
            if (pending.pageKey !== pageKey || hasFlashSuccess) {
                delete allDrafts[pending.pageKey];
            }
            writeJson(draftsKey(userId), allDrafts);
        }
        removeKey(pendingSubmitKey(userId));
        return;
    }

    // Retour direct en GET sans succès ni erreur de validation (ex. reprise après veille sur POST expiré) :
    // on consomme uniquement le marqueur de soumission et on laisse le brouillon prêt à être restauré.
    removeKey(pendingSubmitKey(userId));
}

function scheduleSave(userId) {
    if (!userId) return;
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => saveCurrentPageDraft(userId), 250);
}

export function initWorkPersistence() {
    consumeResetCookie();

    const userId = getMetaContent('wetchah-auth-user');
    if (!userId) {
        return;
    }

    initializedUserId = userId;
    recordActivePage(userId);
    reconcilePendingSubmit(userId);

    let hydrated = false;
    const hydrate = () => {
        if (hydrated) return;
        hydrated = true;
        captureBaselines();
        restoreCurrentPageDraft(userId);
    };

    document.addEventListener('alpine:initialized', () => setTimeout(hydrate, 0), { once: true });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(hydrate, 50), { once: true });
    } else {
        setTimeout(hydrate, 50);
    }

    document.addEventListener('input', (event) => {
        if (event.isTrusted && isEligibleField(event.target)) {
            scheduleSave(userId);
        }
    });

    document.addEventListener('change', (event) => {
        if (event.isTrusted && isEligibleField(event.target)) {
            scheduleSave(userId);
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!isTrackableForm(form)) {
            return;
        }
        saveCurrentPageDraft(userId);
        const index = Array.from(document.forms).indexOf(form);
        writeJson(pendingSubmitKey(userId), {
            pageKey: getPageKey(),
            formKey: formIdentifier(form, Math.max(0, index)),
            submittedAt: Date.now(),
        });
    }, true);

    window.addEventListener('pagehide', () => {
        saveCurrentPageDraft(userId);
    });
}

window.WetchahWorkResume = {
    registerAdapter(key, adapter) {
        if (!key || !adapter) return;
        adapters.set(key, adapter);

        if (restoredAdaptersPayload && key in restoredAdaptersPayload && typeof adapter.restore === 'function') {
            try {
                if (adapter.restore(restoredAdaptersPayload[key]) && !hasShownRestoreToast && window.toast?.info) {
                    hasShownRestoreToast = true;
                    window.toast.info('Travail en cours restauré', 'Vos saisies non enregistrées ont été rétablies.');
                }
                delete restoredAdaptersPayload[key];
            } catch {
                // Ignorer.
            }
        }
    },

    notifyDirty() {
        if (initializedUserId) {
            scheduleSave(initializedUserId);
        }
    },

    prepareStandby() {
        const userId = initializedUserId || getMetaContent('wetchah-auth-user');
        if (!userId) {
            return '';
        }
        saveCurrentPageDraft(userId);
        recordActivePage(userId);
        return getRelativeUrl();
    },

    clearForUser(userId) {
        clearUserWork(userId);
    },

    consumeResetCookie,
};
