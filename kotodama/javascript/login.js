const togglePassword = document.getElementById('toggle-password');
const passwordField = document.getElementById('password-field');

togglePassword.addEventListener('click', function() {
const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
passwordField.setAttribute('type', type);

this.classList.toggle('fa-eye-slash');
});