<dialog id="signup-dialog" aria-labelledby="signup-title">
    <button class="close-dialog" type="button" aria-label="Close dialog">×</button>
    <h2 id="signup-title">See through Aeris.</h2>
    <p>Create your account to start exploring aerial video analysis.</p>
    <form id="signup-form">
        <label for="name">Name</label><input id="name" name="name" autocomplete="name" maxlength="255" required>
        <label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" maxlength="255" required>
        <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        <label for="password-confirmation">Confirm password</label><input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        <p id="signup-message" role="status" aria-live="polite"></p>
        <button class="submit-button" type="submit">Create account</button>
    </form>
</dialog>
