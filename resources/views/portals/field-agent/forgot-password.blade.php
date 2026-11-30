@extends('portals.field-agent.password-reset-layout')

@section('hero-title')
    Forgot your<br>password?
@endsection

@section('hero-description')
    No worries. Enter your registered mobile number and we will send
    you a secure OTP to verify your identity and recover your account.
@endsection

@section('card-title')
    Forgot Password
@endsection

@section('card-description')
    Enter your registered mobile number to receive a six-digit verification code.
@endsection

@section('panel-content')

<form method="POST"
      action="{{ route('field-agent.password.send-otp') }}"
      id="rbkForgotForm">
    @csrf

    <div class="rbk-form-group">
        <label for="mobile">Registered Mobile Number</label>

        <div class="rbk-input-wrap">
            <input
                type="tel"
                id="mobile"
                name="mobile"
                class="rbk-input @error('mobile') is-invalid @enderror"
                placeholder="Enter your 10-digit mobile number"
                value="{{ old('mobile') }}"
                inputmode="numeric"
                maxlength="10"
                pattern="[0-9]{10}"
                autocomplete="tel"
                required
                autofocus
            >
        </div>

        <p class="rbk-input-hint">
            Enter the mobile number registered with your Field Agent account.
        </p>
    </div>

    <button type="submit"
            class="rbk-continue-button"
            id="rbkContinueButton">
        <span class="rbk-button-text">Send Verification OTP</span>
        <span class="rbk-button-arrow" aria-hidden="true">→</span>
        <span class="rbk-button-spinner" aria-hidden="true"></span>
    </button>
</form>

@endsection

@section('page-scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('rbkForgotForm');
    const mobile = document.getElementById('mobile');
    const button = document.getElementById('rbkContinueButton');

    if (!form || !mobile || !button) return;

    mobile.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 10);
    });

    form.addEventListener('submit', function (event) {
        mobile.value = mobile.value.replace(/\D/g, '');

        if (!/^[0-9]{10}$/.test(mobile.value)) {
            event.preventDefault();
            mobile.classList.add('is-invalid');
            mobile.focus();
            return;
        }

        button.disabled = true;
        button.classList.add('is-loading');
    });
});
</script>
@endsection
