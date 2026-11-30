@extends('portals.field-agent.password-reset-layout')

@section('hero-title')
    Create a new<br>password.
@endsection

@section('hero-description')
    Your identity has been verified. Set a strong new password to protect
    your Field Agent account and regain secure access to your workspace.
@endsection

@section('card-title')
    Reset Password
@endsection

@section('card-description')
    Create a new password for your Field Agent account.
@endsection

@section('panel-content')

<form method="POST"
      action="{{ route('field-agent.password.update') }}"
      id="rbkResetPasswordForm">
    @csrf

    <div class="rbk-form-group">
        <label for="password">New Password</label>

        <div class="rbk-input-wrap">
            <input
                type="password"
                id="password"
                name="password"
                class="rbk-input @error('password') is-invalid @enderror"
                placeholder="Enter your new password"
                autocomplete="new-password"
                required
                minlength="8"
            >
        </div>

        <p class="rbk-input-hint">
            Use at least 8 characters for your new password.
        </p>
    </div>

    <div class="rbk-form-group">
        <label for="password_confirmation">Confirm New Password</label>

        <div class="rbk-input-wrap">
            <input
                type="password"
                id="password_confirmation"
                name="password_confirmation"
                class="rbk-input"
                placeholder="Re-enter your new password"
                autocomplete="new-password"
                required
                minlength="8"
            >
        </div>
    </div>

    <p class="rbk-mpin-hint" id="rbkPasswordHint" aria-live="polite">
        <span class="rbk-hint-shield">✓</span>
        Choose a password that you have not used before.
    </p>

    <button type="submit"
            class="rbk-continue-button"
            id="rbkContinueButton">
        <span class="rbk-button-text">Update Password</span>
        <span class="rbk-button-arrow" aria-hidden="true">→</span>
        <span class="rbk-button-spinner" aria-hidden="true"></span>
    </button>
</form>

@endsection

@section('page-scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('rbkResetPasswordForm');
    const password = document.getElementById('password');
    const confirmation = document.getElementById('password_confirmation');
    const button = document.getElementById('rbkContinueButton');
    const hint = document.getElementById('rbkPasswordHint');

    if (!form || !password || !confirmation || !button) return;

    form.addEventListener('submit', function (event) {
        password.classList.remove('is-invalid');
        confirmation.classList.remove('is-invalid');

        if (password.value.length < 8) {
            event.preventDefault();
            password.classList.add('is-invalid');
            password.focus();

            if (hint) {
                hint.textContent = 'Password must contain at least 8 characters.';
                hint.style.color = '#d94848';
            }

            return;
        }

        if (password.value !== confirmation.value) {
            event.preventDefault();
            confirmation.classList.add('is-invalid');
            confirmation.focus();

            if (hint) {
                hint.textContent = 'Your password and confirmation password do not match.';
                hint.style.color = '#d94848';
            }

            return;
        }

        button.disabled = true;
        button.classList.add('is-loading');
    });
});
</script>
@endsection
