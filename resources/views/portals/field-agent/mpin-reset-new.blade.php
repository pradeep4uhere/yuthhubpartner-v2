@extends('portals.field-agent.password-reset-layout')

@section('hero-title')
    Create your<br>new MPIN
@endsection

@section('hero-description')
    Your mobile number has been verified successfully.
    Set a new six-digit MPIN to secure your Field Agent account.
@endsection

@section('card-title')
    Set New MPIN
@endsection

@section('card-description')
    Create a new six-digit MPIN and confirm it below.
@endsection

@section('panel-content')

<form method="POST"
      action="{{ route('field-agent.mpin.reset.update') }}"
      id="rbkNewMpinForm">
    @csrf

    <div class="rbk-form-group">
        <label for="mpin">New MPIN</label>

        <div class="rbk-input-wrap">
            <input
                type="password"
                id="mpin"
                name="mpin"
                class="rbk-input @error('mpin') is-invalid @enderror"
                placeholder="Enter your new 6-digit MPIN"
                inputmode="numeric"
                maxlength="6"
                pattern="[0-9]{6}"
                autocomplete="new-password"
                required
                autofocus
            >
        </div>

        @error('mpin')
            <p class="rbk-input-hint" style="color:#dc3545;">
                {{ $message }}
            </p>
        @enderror
    </div>

    <div class="rbk-form-group">
        <label for="mpin_confirmation">Confirm New MPIN</label>

        <div class="rbk-input-wrap">
            <input
                type="password"
                id="mpin_confirmation"
                name="mpin_confirmation"
                class="rbk-input"
                placeholder="Re-enter your new 6-digit MPIN"
                inputmode="numeric"
                maxlength="6"
                pattern="[0-9]{6}"
                autocomplete="new-password"
                required
            >
        </div>

        <p class="rbk-input-hint">
            Your MPIN must contain exactly six digits.
        </p>
    </div>

    <button type="submit"
            class="rbk-continue-button"
            id="rbkNewMpinButton">
        <span class="rbk-button-text">Update MPIN</span>
        <span class="rbk-button-arrow" aria-hidden="true">→</span>
        <span class="rbk-button-spinner" aria-hidden="true"></span>
    </button>
</form>

@endsection

@section('page-scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('rbkNewMpinForm');
    const mpin = document.getElementById('mpin');
    const confirmation = document.getElementById('mpin_confirmation');
    const button = document.getElementById('rbkNewMpinButton');

    if (!form || !mpin || !confirmation || !button) return;

    [mpin, confirmation].forEach(function (input) {
        input.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 6);
            this.classList.remove('is-invalid');
        });
    });

    form.addEventListener('submit', function (event) {
        mpin.value = mpin.value.replace(/\D/g, '');
        confirmation.value = confirmation.value.replace(/\D/g, '');

        if (!/^[0-9]{6}$/.test(mpin.value)) {
            event.preventDefault();
            mpin.classList.add('is-invalid');
            mpin.focus();
            return;
        }

        if (!/^[0-9]{6}$/.test(confirmation.value)) {
            event.preventDefault();
            confirmation.classList.add('is-invalid');
            confirmation.focus();
            return;
        }

        if (mpin.value !== confirmation.value) {
            event.preventDefault();
            confirmation.classList.add('is-invalid');
            confirmation.focus();
            return;
        }

        button.disabled = true;
        button.classList.add('is-loading');
    });
});
</script>
@endsection
