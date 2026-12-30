import './bulk-incomplete';

const passwordToggle = document.querySelector('[data-password-toggle]');
if (passwordToggle) {
    const passwordInput = document.getElementById(passwordToggle.getAttribute('aria-controls'));
    const passwordSlash = passwordToggle.querySelector('[data-password-slash]');
    if (!passwordInput || !passwordSlash) {
        console.error('Password visibility control is missing its input or icon.');
    } else {
        passwordToggle.hidden = false;
        passwordToggle.addEventListener('click', () => {
            const isVisible = passwordInput.type === 'password';
            passwordInput.type = isVisible ? 'text' : 'password';
            passwordToggle.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
            passwordToggle.setAttribute('aria-pressed', String(isVisible));
            passwordSlash.toggleAttribute('hidden', !isVisible);
        });
    }
}

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm ?? 'Are you sure?')) {
            event.preventDefault();
        }
    });
});
