const appEl = document.getElementById('app');

if (appEl) {

const form = appEl.querySelector('#login-form');
const emailInput = appEl.querySelector('#email');
const passwordInput = appEl.querySelector('#password');
const rememberInput = appEl.querySelector('#remember');
const submitBtn = appEl.querySelector('#submit-btn');
const submitLabel = appEl.querySelector('#submit-label');
const submitSpinner = appEl.querySelector('#submit-spinner');
const generalErrorEl = appEl.querySelector('#general-error');
const generalErrorText = appEl.querySelector('#general-error-text');
const emailErrorEl = appEl.querySelector('#email-error');
const passwordErrorEl = appEl.querySelector('#password-error');
const togglePasswordBtn = appEl.querySelector('#toggle-password');

const loginUrl = appEl.dataset.loginUrl;
const dashboardUrl = appEl.dataset.dashboardUrl;

function setFieldError(input, errorEl, message) {
    if (message) {
        input.classList.add('border-red-300', 'focus:border-red-400', 'focus:ring-red-100');
        input.classList.remove('border-brand-rose', 'focus:border-brand-maroon', 'focus:ring-brand-maroon/10');
        errorEl.textContent = message;
        errorEl.classList.remove('hidden');
    } else {
        input.classList.remove('border-red-300', 'focus:border-red-400', 'focus:ring-red-100');
        input.classList.add('border-brand-rose', 'focus:border-brand-maroon', 'focus:ring-brand-maroon/10');
        errorEl.textContent = '';
        errorEl.classList.add('hidden');
    }
}

function setLoading(loading) {
    submitBtn.disabled = loading;
    submitSpinner.classList.toggle('hidden', !loading);
    submitLabel.textContent = loading ? 'Signing In...' : 'Sign In';
}

togglePasswordBtn?.addEventListener('click', () => {
    const isPassword = passwordInput.type === 'password';
    passwordInput.type = isPassword ? 'text' : 'password';
    togglePasswordBtn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
    appEl.querySelector('#eye-open')?.classList.toggle('hidden', !isPassword);
    appEl.querySelector('#eye-closed')?.classList.toggle('hidden', isPassword);
});

form?.addEventListener('submit', async (event) => {
    event.preventDefault();

    setFieldError(emailInput, emailErrorEl, '');
    setFieldError(passwordInput, passwordErrorEl, '');
    generalErrorEl.classList.add('hidden');
    generalErrorText.textContent = '';
    setLoading(true);

    try {
        const response = await fetch(loginUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                email: emailInput.value,
                password: passwordInput.value,
                remember: rememberInput.checked,
            }),
        });

        const data = await response.json().catch(() => ({}));

        if (response.status === 422) {
            const fieldErrors = data.errors || {};
            setFieldError(emailInput, emailErrorEl, fieldErrors.email?.[0] ?? '');
            setFieldError(passwordInput, passwordErrorEl, fieldErrors.password?.[0] ?? '');

            return;
        }

        if (!response.ok) {
            generalErrorText.textContent = response.status === 419
                ? 'Your sign in session has expired. Please refresh this page and try again.'
                : data.message || 'Something went wrong. Please try again.';
            generalErrorEl.classList.remove('hidden');

            return;
        }

        window.location.href = data.redirect || dashboardUrl;
    } catch {
        generalErrorText.textContent = 'Unable to connect. Please check your connection and try again.';
        generalErrorEl.classList.remove('hidden');
    } finally {
        setLoading(false);
    }
});
}
