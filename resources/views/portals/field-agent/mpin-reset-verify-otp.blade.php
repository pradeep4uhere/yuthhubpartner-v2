@extends('portals.field-agent.password-reset-layout')

@section('hero-title')
    Verify your<br>identity
@endsection

@section('hero-description')
    We have sent a secure six-digit OTP to your registered mobile number.
    Enter the code below to continue resetting your MPIN.
@endsection

@section('card-title')
    Verify OTP
@endsection

@section('card-description')
    Enter the six-digit verification code sent to {{ $maskedMobile }}.
@endsection

@section('panel-content')

<form method="POST"
      action="{{ route('field-agent.mpin.reset.verify-otp') }}"
      id="rbkMpinOtpForm">
    @csrf

    <div class="rbk-form-group">
        <label for="otp">Six-Digit Verification OTP</label>

        <div class="rbk-input-wrap">
            <input
                type="tel"
                id="otp"
                name="otp"
                class="rbk-input @error('otp') is-invalid @enderror"
                placeholder="Enter your 6-digit OTP"
                inputmode="numeric"
                maxlength="6"
                pattern="[0-9]{6}"
                autocomplete="one-time-code"
                required
                autofocus
            >
        </div>

        @error('otp')
            <p class="rbk-input-hint" style="color:#dc3545;">
                {{ $message }}
            </p>
        @enderror

        <p class="rbk-input-hint">
            OTP is valid for 10 minutes. Do not share it with anyone.
        </p>
    </div>

    <button type="submit"
            class="rbk-continue-button"
            id="rbkMpinOtpButton">
        <span class="rbk-button-text">Verify OTP</span>
        <span class="rbk-button-arrow" aria-hidden="true">→</span>
        <span class="rbk-button-spinner" aria-hidden="true"></span>
    </button>
</form>

<div style="text-align:center; margin-top:20px;">
    <a href="{{ route('field-agent.mpin.reset.request') }}"
       style="font-size:12px; color:#2865dc; font-weight:600; text-decoration:none;">
        Request a new OTP
    </a>
</div>

@endsection

@section('page-scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('rbkMpinOtpForm');
    const otp = document.getElementById('otp');
    const button = document.getElementById('rbkMpinOtpButton');

    if (!form || !otp || !button) return;

    otp.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
        this.classList.remove('is-invalid');
    });

    form.addEventListener('submit', function (event) {
        otp.value = otp.value.replace(/\D/g, '');

        if (!/^[0-9]{6}$/.test(otp.value)) {
            event.preventDefault();
            otp.classList.add('is-invalid');
            otp.focus();
            return;
        }

        button.disabled = true;
        button.classList.add('is-loading');
    });
});
</script>
@endsection
