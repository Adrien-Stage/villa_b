/**
 * Pilote caméra navigateur pour l'écran scanner mobile (Boutique).
 * Chargé dynamiquement pour ne pas alourdir les autres pages.
 */
export function initShopScanner({
    readerElementId,
    scanEndpoint,
    csrfToken,
    onResult,
    onCameraError,
    onCameraReady,
}) {
    let scannerInstance = null;
    let lastCode = null;
    let lastScannedAt = 0;
    let sending = false;

    const COOLDOWN_MS = 1500;

    function playBeep(success = true) {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (! AudioCtx) return;
            const ctx = new AudioCtx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = success ? 'sine' : 'sawtooth';
            osc.frequency.value = success ? 1046 : 260;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + (success ? 0.11 : 0.22));
        } catch (_) {
            // Audio optionnel selon politique navigateur
        }

        if (navigator.vibrate) {
            navigator.vibrate(success ? 60 : [60, 40, 60]);
        }
    }

    async function submitCode(rawCode) {
        const code = String(rawCode || '').trim();
        if (! code || sending) return;

        sending = true;
        try {
            const response = await fetch(scanEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ code }),
            });

            const payload = await response.json().catch(() => ({
                ok: false,
                message: 'Réponse invalide du serveur.',
            }));

            playBeep(Boolean(payload.ok));
            onResult?.({
                ok: Boolean(payload.ok),
                code,
                product: payload.product || null,
                message: payload.message || null,
            });
        } catch (_) {
            playBeep(false);
            onResult?.({
                ok: false,
                code,
                product: null,
                message: 'Erreur réseau lors de l’envoi vers la caisse.',
            });
        } finally {
            sending = false;
        }
    }

    async function startCamera() {
        if (! window.isSecureContext && ! ['localhost', '127.0.0.1'].includes(window.location.hostname)) {
            onCameraError?.(
                'La caméra sur mobile nécessite une connexion sécurisée (HTTPS). Utilisez le champ de saisie ci-dessous ou ouvrez Wetchah en HTTPS.'
            );
            return;
        }

        try {
            const { Html5Qrcode, Html5QrcodeSupportedFormats } = await import('html5-qrcode');
            scannerInstance = new Html5Qrcode(readerElementId, {
                formatsToSupport: [
                    Html5QrcodeSupportedFormats.QR_CODE,
                    Html5QrcodeSupportedFormats.EAN_13,
                    Html5QrcodeSupportedFormats.EAN_8,
                    Html5QrcodeSupportedFormats.UPC_A,
                    Html5QrcodeSupportedFormats.UPC_E,
                    Html5QrcodeSupportedFormats.CODE_128,
                    Html5QrcodeSupportedFormats.CODE_39,
                ],
                verbose: false,
            });

            await scannerInstance.start(
                { facingMode: 'environment' },
                { fps: 12, qrbox: { width: 240, height: 180 } },
                (decodedText) => {
                    const now = Date.now();
                    if (decodedText === lastCode && now - lastScannedAt < COOLDOWN_MS) {
                        return;
                    }
                    lastCode = decodedText;
                    lastScannedAt = now;
                    submitCode(decodedText);
                },
                () => {}
            );

            onCameraReady?.();
        } catch (err) {
            onCameraError?.(
                err?.message
                    ? `Caméra indisponible (${err.message}). Vous pouvez saisir le code manuellement ci-dessous.`
                    : 'Caméra indisponible ou permission refusée. Saisissez le code manuellement ci-dessous.'
            );
        }
    }

    async function stopCamera() {
        if (scannerInstance) {
            try {
                await scannerInstance.stop();
                await scannerInstance.clear();
            } catch (_) {
                // Ignorer si déjà arrêtée
            }
        }
    }

    return {
        startCamera,
        stopCamera,
        submitCode,
    };
}
