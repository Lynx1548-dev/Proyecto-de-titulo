@auth
    <script>
        (() => {
            const timeout = @js((int) config('session.lifetime') * 60 * 1000);
            const loginUrl = @js(route('filament.admin.auth.login'));
            const activityUrl = @js(route('session.activity'));
            const logoutUrl = @js(route('session.idle-logout'));
            const csrfToken = @js(csrf_token());
            const storageKey = @js('rentacar-activity-'.hash('sha256', session()->getId()));
            let lastActivity = Date.now();
            let lastSent = Date.now();
            let pending = null;
            let inFlight = false;
            let leaving = false;

            const readActivity = () => {
                try { return Math.max(lastActivity, Number(localStorage.getItem(storageKey)) || 0); }
                catch { return lastActivity; }
            };
            const saveActivity = () => {
                try { localStorage.setItem(storageKey, String(lastActivity)); } catch {}
            };
            const post = (url) => fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            });
            const leave = async () => {
                if (leaving) return;
                leaving = true;
                clearTimeout(pending);
                try { await post(logoutUrl); } catch {}
                window.location.replace(loginUrl);
            };
            const notifyActivity = async () => {
                if (inFlight || leaving) return;
                inFlight = true;
                lastSent = Date.now();
                try {
                    const response = await post(activityUrl);
                    if (response.status === 401 || response.status === 419) {
                        leaving = true;
                        window.location.replace(loginUrl);
                    }
                } catch {} finally { inFlight = false; }
            };
            const interact = (event) => {
                if (!event.isTrusted || leaving) return;
                if (Date.now() - readActivity() >= timeout) { leave(); return; }
                lastActivity = Date.now();
                saveActivity();
                clearTimeout(pending);
                if (lastActivity - lastSent >= 30000) notifyActivity();
                // Send the last interaction too, even after a short burst of activity.
                pending = setTimeout(notifyActivity, 1000);
            };

            saveActivity();
            ['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart'].forEach((name) => {
                document.addEventListener(name, interact, { passive: true });
            });
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && Date.now() - readActivity() >= timeout) leave();
            });
            setInterval(() => {
                if (Date.now() - readActivity() >= timeout) leave();
            }, 1000);
        })();
    </script>
@endauth
