<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (() => {
        const form = document.querySelector('[data-check-email]');
        if (!form) return;
        const email = form.elements.email;
        let timer;
        let pending;
        function cancel() {
            clearTimeout(timer);
            pending?.abort();
        }
        email.addEventListener('input', () => {
            cancel();
            if (email.validity.valid) timer = setTimeout(check, 500);
        });
        email.addEventListener('change', () => {
            if (timer && email.validity.valid) check();
        });
        form.addEventListener('submit', cancel);
        async function check() {
            cancel();
            timer = null;
            pending = new AbortController();
            try {
                const response = await fetch(form.dataset.checkEmail, {
                    method: 'POST',
                    headers: {Accept: 'application/json'},
                    body: new URLSearchParams({_token: form.elements._token.value, email: email.value}),
                    signal: pending.signal,
                });
                if (response.status === 200 && !response.redirected) {
                    const {redirect} = await response.json();
                    if (redirect) location.assign(redirect);
                }
            } catch {
                // Submission checks the email again if the live check fails.
            }
        }
    })();
</script>
