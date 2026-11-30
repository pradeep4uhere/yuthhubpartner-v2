@extends('portals.field-agent.password-reset-layout')

@section('hero-title')
    Reset your<br>MPIN?
@endsection

@section('hero-description')
    Forgot your MPIN? No worries. Verify your registered mobile number
    using a secure OTP and create a new six-digit MPIN.
@endsection

@section('card-title')
    Reset MPIN
@endsection

@section('card-description')
    Your OTP will be sent to your registered Field Agent mobile number.
@endsection

@section('panel-content')

@if(session('error'))
    <div class="alert alert-danger mb-3">
        {{ session('error') }}
    </div>
@endif

@if(session('success'))
    <div class="alert alert-success mb-3">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger mb-3">
        @foreach($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="rbk-form-group">
    <label>Registered Mobile Number</label>

    <div class="rbk-input-wrap">
        <input
            type="text"
            class="rbk-input"
            value="{{ $maskedMobile }}"
            readonly
            aria-label="Registered mobile number"
        >
    </div>

    <p class="rbk-input-hint">
        For security, your registered mobile number is partially hidden.
    </p>
</div>

<form method="POST"
      action="{{ route('field-agent.mpin.reset.send-otp') }}"
      id="rbkMpinResetForm">
    @csrf

    <button type="submit"
            class="rbk-continue-button"
            id="rbkMpinContinueButton">
        <span class="rbk-button-text">Send Verification OTP</span>
        <span class="rbk-button-arrow" aria-hidden="true">→</span>
        <span class="rbk-button-spinner" aria-hidden="true"></span>
    </button>
</form>

<div style="text-align:center; margin-top:20px;">
    <a href="{{ route('field-agent.mpin.verify') }}"
       style="font-size:12px; color:#2865dc; font-weight:600; text-decoration:none;">
        ← Back to MPIN Verification
    </a>
</div>

@endsection

@section('page-scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('rbkMpinResetForm');
    const button = document.getElementById('rbkMpinContinueButton');

    if (!form || !button) return;

    form.addEventListener('submit', function () {
        button.disabled = true;
        button.classList.add('is-loading');
    });
});
</script>
@endsection
