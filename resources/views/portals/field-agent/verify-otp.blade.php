@extends('portals.field-agent.password-reset-layout')

@section('hero-title')
    Verify your<br>identity.
@endsection

@section('hero-description')
    We have sent a six-digit verification code to your registered mobile
    number. Enter the OTP to securely continue with your password recovery.
@endsection

@section('card-title')
    Verify OTP
@endsection

@section('card-description')
    Enter the six-digit verification code sent to your registered mobile number.
@endsection

@section('panel-content')

<div class="rbk-profile">
    <div class="rbk-avatar" aria-hidden="true">FA</div>

    <div class="rbk-profile-details">
        <strong>Registered Mobile Number</strong>
        <span>
            +91 ******{{ substr($mobile ?? '', -4) }}
        </span>
    </div>

    <div class="rbk-profile-status" title="OTP verification">
        <span></span>
    </div>
</div>

<form method="POST"
      action="{{ route('field-agent.password.verify-otp') }}"
      id="rbkOtpForm">
    @csrf

    <div class="rbk-mpin-label-row">
        <label for="rbkOtpDigit1">Enter verification OTP</label>
        <span>6 DIGITS</span>
    </div>

    <div class="rbk-digit-boxes" id="rbkOtpDigitBoxes">
        @for ($i = 1; $i <= 6; $i++)
            <input
                type="password"
                id="rbkOtpDigit{{ $i }}"
                class="rbk-digit"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="1"
                autocomplete="{{ $i === 1 ? 'one-time-code' : 'off' }}"
                aria-label="OTP digit {{ $i }}"
                @if ($i === 1) autofocus @endif
            >
        @endfor
    </div>

    <input type="hidden" name="otp" id="rbkOtpValue" value="">

    <p class="rbk-mpin-hint" id="rbkOtpHint" aria-live="polite">
        <span class="rbk-hint-shield">✓</span>
        Your verification code is confidential. Never share it with anyone.
    </p>

    <button type="submit"
            class="rbk-continue-button"
            id="rbkContinueButton">
        <span class="rbk-button-text">Verify OTP</span>
        <span class="rbk-button-arrow" aria-hidden="true">→</span>
        <span class="rbk-button-spinner" aria-hidden="true"></span>
    </button>
</form>

<div class="rbk-resend-section">
    <span>Didn't receive the OTP?</span>

    <form method="POST"
          action="{{ route('field-agent.password.send-otp') }}"
          id="rbkResendForm">
        @csrf
        <input type="hidden" name="mobile" value="{{ $mobile }}">

        <button type="submit" class="rbk-resend-button">
            Resend OTP
        </button>
    </form>
</div>

@endsection

@section('page-scripts')
<style>
    .rbk-profile {
        display: flex;
        align-items: center;
        gap: 13px;
        margin-bottom: 29px;
        padding: 15px;
        border: 1px solid #edf0f6;
        border-radius: 14px;
        background: #fbfcff;
    }

    .rbk-avatar {
        display: grid;
        place-items: center;
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        border: 3px solid #fff;
        border-radius: 50%;
        background: linear-gradient(140deg, #4389e5, #194f9d);
        box-shadow: 0 5px 15px rgba(47,109,204,.18);
        color: #fff;
        font-size: 15px;
        font-weight: 700;
    }

    .rbk-profile-details { flex: 1; min-width: 0; }

    .rbk-profile-details strong {
        display: block;
        color: #30364f;
        font-size: 12px;
        font-weight: 700;
    }

    .rbk-profile-details span {
        display: block;
        margin-top: 5px;
        color: #929aaa;
        font-size: 10px;
    }

    .rbk-profile-status {
        display: grid;
        place-items: center;
        width: 25px;
        height: 25px;
        flex: 0 0 25px;
        border: 1px solid #d7f4e6;
        border-radius: 50%;
        background: #edfbf4;
    }

    .rbk-profile-status span {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #28b878;
    }

    .rbk-resend-section {
        display: flex;
        align-items: center;
        justify-content: center;
        flex-wrap: wrap;
        gap: 5px;
        margin-top: 19px;
        color: #929aaa;
        font-size: 10px;
    }

    .rbk-resend-button {
        padding: 4px 6px;
        border: none;
        background: transparent;
        color: #2f6dcc;
        font-family: inherit;
        font-size: 10px;
        font-weight: 700;
        cursor: pointer;
    }

    .rbk-resend-button:hover { color: #194f9d; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('rbkOtpForm');
    const boxes = Array.from(document.querySelectorAll('#rbkOtpDigitBoxes .rbk-digit'));
    const otpInput = document.getElementById('rbkOtpValue');
    const button = document.getElementById('rbkContinueButton');
    const hint = document.getElementById('rbkOtpHint');

    if (!form || boxes.length !== 6 || !otpInput || !button) return;

    function updateOtp() {
        otpInput.value = boxes.map(box => box.value).join('');

        boxes.forEach(box => {
            box.classList.toggle('filled', box.value !== '');
            box.classList.remove('invalid');
        });
    }

    function fillDigits(value, startIndex) {
        const digits = value.replace(/\D/g, '').slice(0, 6);
        const start = Math.max(0, Math.min(startIndex, 5));

        for (let i = start; i < 6; i++) {
            boxes[i].value = '';
        }

        for (let i = 0; i < digits.length && start + i < 6; i++) {
            boxes[start + i].value = digits[i];
        }

        updateOtp();

        const nextIndex = Math.min(start + digits.length, 5);
        boxes[nextIndex].focus();
    }

    boxes.forEach(function (box, index) {
        box.addEventListener('input', function () {
            const digits = this.value.replace(/\D/g, '');

            if (digits.length > 1) {
                fillDigits(digits, index);
                return;
            }

            this.value = digits.slice(0, 1);
            updateOtp();

            if (this.value && index < 5) {
                boxes[index + 1].focus();
            }
        });

        box.addEventListener('keydown', function (event) {
            if (event.key === 'Backspace') {
                if (this.value === '' && index > 0) {
                    boxes[index - 1].focus();
                    boxes[index - 1].value = '';
                } else {
                    this.value = '';
                }

                updateOtp();
                event.preventDefault();
                return;
            }

            if (event.key === 'ArrowLeft' && index > 0) {
                boxes[index - 1].focus();
                event.preventDefault();
            }

            if (event.key === 'ArrowRight' && index < 5) {
                boxes[index + 1].focus();
                event.preventDefault();
            }
        });

        box.addEventListener('paste', function (event) {
            event.preventDefault();

            const pasted = event.clipboardData
                ? event.clipboardData.getData('text')
                : '';

            fillDigits(pasted, 0);
        });

        box.addEventListener('focus', function () {
            this.select();
        });
    });

    form.addEventListener('submit', function (event) {
        updateOtp();

        if (!/^\d{6}$/.test(otpInput.value)) {
            event.preventDefault();

            boxes.forEach(box => {
                if (!box.value) box.classList.add('invalid');
            });

            if (hint) {
                hint.textContent = 'Please enter all six digits of your OTP.';
                hint.style.color = '#d94848';
            }

            const firstEmpty = boxes.find(box => box.value === '');
            if (firstEmpty) firstEmpty.focus();

            return;
        }

        button.disabled = true;
        button.classList.add('is-loading');
    });

    const resendForm = document.getElementById('rbkResendForm');

    if (resendForm) {
        resendForm.addEventListener('submit', function () {
            const resendButton = this.querySelector('button');
            resendButton.disabled = true;
            resendButton.textContent = 'Sending...';
        });
    }

    if (boxes.every(box => box.value === '')) {
        boxes[0].focus();
    }
});
</script>
@endsection
