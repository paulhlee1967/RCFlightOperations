/**
 * Public membership application form — fee quotes, signature pad, Stripe Payment Element.
 */
(function () {
    'use strict';

    const cfg = window.MEMBERSHIP_APPLY || {};
    const form = document.getElementById('membership-apply-form');
    if (!form) return;

    const feeSummary = document.getElementById('fee-summary');
    const paymentCard = document.getElementById('payment-card');
    const paymentPlaceholder = document.getElementById('payment-placeholder');
    const paymentElementMount = document.getElementById('payment-element');
    const paymentErrors = document.getElementById('payment-errors');
    const formErrors = document.getElementById('form-errors');
    const submitBtn = document.getElementById('submit-btn');
    const badgePhoto = document.getElementById('badge_photo');
    const badgeWrap = document.getElementById('badge-photo-wrap');
    const badgeStar = document.getElementById('badge-required-star');
    const badgeExisting = document.getElementById('badge-photo-existing');
    const badgePreview = document.getElementById('badge-photo-preview');
    const signatureCanvas = document.getElementById('signature-pad');
    const signatureData = document.getElementById('signature_data');
    const signatureClear = document.getElementById('signature-clear');
    const applyStep2 = document.getElementById('apply-step-2');
    const amaVerifyBtn = document.getElementById('ama-verify-btn');
    const amaVerifyErrors = document.getElementById('ama-verify-errors');
    const amaGateForm = document.getElementById('ama-gate-form');
    const amaGateSuccess = document.getElementById('ama-gate-success');

    let amaVerified = !!cfg.amaVerified;
    let stripe = null;
    let elements = null;
    let paymentElement = null;
    let quoteWaivesPayment = false;
    let paymentMounted = false;
    let pendingClientSecret = null;
    let pendingConfirmUrl = null;
    let hasBadgeOnFile = !!(cfg.clubPrefill && cfg.clubPrefill.badge_photo_url);

    function money(n) {
        return '$' + Number(n).toFixed(2);
    }

    function getKind() {
        const checked = form.querySelector('input[name="application_kind"]:checked');
        if (checked) return checked.value;
        const hidden = form.querySelector('input[name="application_kind"][type="hidden"]');
        return hidden ? hidden.value : 'new';
    }

    function updateBadgeRequirement() {
        const isNew = getKind() === 'new';
        const required = isNew && !hasBadgeOnFile;
        if (badgePhoto) {
            badgePhoto.required = required;
        }
        if (badgeWrap) {
            badgeWrap.classList.toggle('opacity-50', !required && !hasBadgeOnFile && !isNew);
        }
        if (badgeStar) {
            badgeStar.classList.toggle('d-none', !required);
        }
    }

    function showExistingBadgePhoto(url) {
        hasBadgeOnFile = !!url;
        if (badgeExisting) {
            badgeExisting.classList.toggle('d-none', !url);
        }
        if (badgePreview && url) {
            badgePreview.src = url;
        }
        updateBadgeRequirement();
    }

    function formQuoteData() {
        const data = new FormData();
        data.append('csrf_token', form.querySelector('[name="csrf_token"]').value);
        data.append('application_kind', getKind());
        data.append('membership_type_slot', form.membership_type_slot.value);
        data.append('coupon_code', form.coupon_code.value);
        if (form.email && form.email.value) {
            data.append('email', form.email.value);
        }
        if (form.ama_number && form.ama_number.value) {
            data.append('ama_number', form.ama_number.value);
        }
        return data;
    }

    async function refreshQuote() {
        const slot = form.membership_type_slot.value;
        if (!slot) {
            feeSummary.classList.add('d-none');
            return;
        }
        try {
            const res = await fetch(cfg.quoteUrl, { method: 'POST', body: formQuoteData() });
            const json = await res.json();
            if (!json.ok || !json.quote) {
                if (json.errors && json.errors.application_kind) {
                    showErrors(json.errors, json.error);
                }
                return;
            }
            const q = json.quote;
            const duesList = q.dues_list != null ? q.dues_list : q.dues;
            const initiationList = q.initiation_list != null ? q.initiation_list : q.initiation;
            document.getElementById('fee-dues').textContent = money(duesList);
            document.getElementById('fee-initiation').textContent = money(initiationList);
            document.getElementById('fee-processing').textContent = money(q.processing_fee);
            document.getElementById('fee-total').textContent = money(q.total);
            const discountRow = document.getElementById('fee-discount-row');
            const discountEl = document.getElementById('fee-discount');
            const discountLabel = document.getElementById('fee-discount-label');
            if (discountRow && discountEl) {
                if (q.discount_applied && q.discount_amount > 0) {
                    discountEl.textContent = '−' + money(q.discount_amount);
                    if (discountLabel) {
                        discountLabel.textContent = q.coupon ? ('Discount (' + q.coupon + ')') : 'Discount';
                    }
                    discountRow.classList.remove('d-none');
                } else {
                    discountRow.classList.add('d-none');
                }
            }
            const compEl = document.getElementById('fee-complimentary');
            if (compEl) {
                if (q.complimentary_message) {
                    compEl.textContent = q.complimentary_message;
                    compEl.classList.remove('d-none');
                } else {
                    compEl.textContent = '';
                    compEl.classList.add('d-none');
                }
            }
            const discountMsg = document.getElementById('fee-discount-msg');
            if (discountMsg) {
                discountMsg.classList.remove('alert-success', 'alert-warning');
                if (q.discount_message && !q.waive_payment) {
                    discountMsg.textContent = q.discount_message;
                    discountMsg.classList.add(q.discount_error ? 'alert-warning' : 'alert-success');
                    discountMsg.classList.remove('d-none');
                } else {
                    discountMsg.textContent = '';
                    discountMsg.classList.add('d-none');
                }
            }
            feeSummary.classList.remove('d-none');
            quoteWaivesPayment = !!q.waive_payment;
            if (paymentCard) {
                paymentCard.classList.toggle('d-none', quoteWaivesPayment);
            }
        } catch (e) {
            console.error(e);
        }
    }

    async function mountPaymentElement(clientSecret) {
        if (!clientSecret) {
            return false;
        }
        if (!cfg.stripePublishableKey) {
            showErrors(null, 'Payment is not configured — add the Stripe publishable key (pk_test_…) under Installation, not just the secret key.');
            return false;
        }
        if (typeof Stripe === 'undefined') {
            showErrors(null, 'Stripe could not load. Check your connection or ad blocker.');
            return false;
        }
        if (!stripe) {
            stripe = Stripe(cfg.stripePublishableKey);
        }
        if (!paymentMounted) {
            elements = stripe.elements({ clientSecret, appearance: { theme: 'stripe' } });
            paymentElement = elements.create('payment');
            paymentElement.mount(paymentElementMount);
            paymentMounted = true;
        }
        if (paymentPlaceholder) {
            paymentPlaceholder.classList.add('d-none');
        }
        paymentElementMount.classList.remove('d-none');
        return true;
    }

    function fieldElement(field) {
        if (field === 'signature') {
            return signatureCanvas;
        }
        const named = form.elements.namedItem(field);
        if (!named || typeof named !== 'object') {
            return null;
        }
        // A radio/checkbox group is a list; highlight the first control in it.
        if (typeof named.length === 'number' && named.tagName === undefined) {
            return named[0] || null;
        }
        return named;
    }

    function invalidFeedbackAfter(el) {
        let sib = el.nextElementSibling;
        while (sib) {
            if (sib.classList && sib.classList.contains('invalid-feedback')) {
                return sib;
            }
            sib = sib.nextElementSibling;
        }
        return null;
    }

    function revealInvalidField() {
        const target = form.querySelector('.is-invalid') || formErrors;
        if (!target || typeof target.scrollIntoView !== 'function') {
            return;
        }
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (typeof target.focus === 'function') {
            target.focus({ preventScroll: true });
        }
    }

    function showErrors(errors, message) {
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        const lines = [];
        if (message) lines.push(message);
        if (errors && typeof errors === 'object') {
            Object.entries(errors).forEach(([field, msg]) => {
                lines.push(msg);
                const input = fieldElement(field);
                if (input) {
                    input.classList.add('is-invalid');
                    const feedback = invalidFeedbackAfter(input);
                    if (feedback) {
                        feedback.textContent = msg;
                    }
                }
            });
        }
        if (lines.length === 0) {
            formErrors.classList.add('d-none');
            formErrors.textContent = '';
            return;
        }
        formErrors.innerHTML = lines.map((l) => '<div>' + escapeHtml(l) + '</div>').join('');
        formErrors.classList.remove('d-none');
        revealInvalidField();
    }

    function escapeHtml(s) {
        const d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    function formatUsDateInput(input) {
        const digits = input.value.replace(/\D/g, '').slice(0, 8);
        let formatted = '';
        if (digits.length > 0) {
            formatted = digits.slice(0, 2);
        }
        if (digits.length > 2) {
            formatted += '/' + digits.slice(2, 4);
        }
        if (digits.length > 4) {
            formatted += '/' + digits.slice(4, 8);
        }
        input.value = formatted;
    }

    function formatUsPhoneInput(input) {
        const digits = input.value.replace(/\D/g, '').slice(0, 10);
        let formatted = '';
        if (digits.length > 0) {
            formatted = '(' + digits.slice(0, 3);
        }
        if (digits.length >= 3) {
            formatted += ') ' + digits.slice(3, 6);
        }
        if (digits.length > 6) {
            formatted += '-' + digits.slice(6, 10);
        }
        input.value = formatted;
    }

    function bindMaskedInput(input, formatter) {
        input.addEventListener('input', () => formatter(input));
        input.addEventListener('paste', (e) => {
            e.preventDefault();
            const text = (e.clipboardData || window.clipboardData).getData('text') || '';
            input.value = text;
            formatter(input);
        });
    }

    document.querySelectorAll('.js-date-us').forEach((input) => {
        bindMaskedInput(input, formatUsDateInput);
    });

    document.querySelectorAll('.js-phone-us').forEach((input) => {
        bindMaskedInput(input, formatUsPhoneInput);
    });

    function showAmaVerifyError(message) {
        if (!amaVerifyErrors) return;
        if (!message) {
            amaVerifyErrors.classList.add('d-none');
            amaVerifyErrors.textContent = '';
            return;
        }
        amaVerifyErrors.textContent = message;
        amaVerifyErrors.classList.remove('d-none');
    }

    function configureApplicationKind(eligible, message) {
        if (!cfg.renewalOpen) return;

        const renewalRadio = document.getElementById('kind_renewal');
        const newRadio = document.getElementById('kind_new');
        const notice = document.getElementById('renewal-eligibility-notice');
        if (!renewalRadio || !newRadio) return;

        if (eligible) {
            renewalRadio.disabled = false;
            renewalRadio.checked = true;
            newRadio.checked = false;
            if (notice) {
                notice.classList.add('d-none');
                notice.textContent = '';
            }
        } else {
            renewalRadio.disabled = true;
            renewalRadio.checked = false;
            newRadio.checked = true;
            if (notice) {
                notice.textContent = message || 'Select New member to apply.';
                notice.classList.remove('d-none');
            }
        }
        updateBadgeRequirement();
        refreshQuote();
    }

    function applyClubPrefill(prefill) {
        if (!prefill || typeof prefill !== 'object') {
            showExistingBadgePhoto('');
            return;
        }
        const textFields = [
            'address_street',
            'address_street2',
            'address_city',
            'address_state',
            'address_postal_code',
            'phone',
            'email',
            'birthday',
            'emergency_contact_name',
            'emergency_contact_relationship',
            'emergency_contact_phone',
        ];
        textFields.forEach((name) => {
            const el = form[name];
            if (!el) return;
            const value = typeof prefill[name] === 'string' ? prefill[name] : '';
            if (value === '') {
                // Keep existing defaults (e.g. State=CA) when club has no value.
                if (name === 'address_state' && !el.value) {
                    el.value = 'CA';
                }
                return;
            }
            el.value = value;
            if (el.classList.contains('js-phone-us')) {
                formatUsPhoneInput(el);
            } else if (el.classList.contains('js-date-us')) {
                formatUsDateInput(el);
            }
        });
        if (form.membership_type_slot && prefill.membership_type_slot) {
            form.membership_type_slot.value = prefill.membership_type_slot;
        }
        showExistingBadgePhoto(typeof prefill.badge_photo_url === 'string' ? prefill.badge_photo_url : '');
    }

    function revealApplicationStep(data) {
        amaVerified = true;
        if (form.first_name) form.first_name.value = data.first_name || '';
        if (form.last_name) form.last_name.value = data.last_name || '';
        if (form.ama_number) form.ama_number.value = data.ama_number || '';
        if (form.ama_expiration) form.ama_expiration.value = data.ama_expiration || '';
        applyClubPrefill(data.club_prefill || {});

        const nameEl = document.getElementById('ama-gate-success-name');
        const numEl = document.getElementById('ama-gate-success-number');
        const expEl = document.getElementById('ama-gate-success-exp');
        if (nameEl) nameEl.textContent = ((data.first_name || '') + ' ' + (data.last_name || '')).trim();
        if (numEl) numEl.textContent = data.ama_number || '';
        if (expEl) expEl.textContent = data.ama_expiration || '';

        if (amaGateForm) amaGateForm.classList.add('d-none');
        if (amaGateSuccess) amaGateSuccess.classList.remove('d-none');
        if (applyStep2) {
            applyStep2.classList.remove('d-none');
            applyStep2.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        configureApplicationKind(!!data.renewal_eligible, data.renewal_message || '');
        refreshQuote();
        if (typeof resizeSignatureCanvas === 'function') {
            requestAnimationFrame(() => resizeSignatureCanvas());
        }
    }

    if (amaVerifyBtn) {
        amaVerifyBtn.addEventListener('click', async () => {
            showAmaVerifyError('');
            const amaNumber = document.getElementById('ama_verify_number')?.value?.trim() || '';
            const lastName = document.getElementById('ama_verify_last_name')?.value?.trim() || '';
            if (!amaNumber || !lastName) {
                showAmaVerifyError('AMA number and last name are required.');
                return;
            }

            amaVerifyBtn.disabled = true;
            amaVerifyBtn.textContent = 'Verifying…';
            const body = new FormData();
            body.append('csrf_token', form.querySelector('[name="csrf_token"]').value);
            body.append('ama_number', amaNumber);
            body.append('last_name', lastName);

            try {
                const res = await fetch(cfg.amaVerifyUrl, { method: 'POST', body });
                const json = await res.json();
                if (!json.ok) {
                    showAmaVerifyError(json.error || 'AMA membership could not be verified.');
                    const lookupDown = !!(json.data && json.data.lookup_down);
                    const manualPanel = document.getElementById('ama-manual-panel');
                    if (manualPanel) {
                        manualPanel.classList.toggle('d-none', !lookupDown);
                    }
                    amaVerifyBtn.disabled = false;
                    amaVerifyBtn.textContent = 'Verify & continue to Step 2';
                    return;
                }
                revealApplicationStep(json.data || {});
            } catch (err) {
                showAmaVerifyError('Network error. Try again.');
                amaVerifyBtn.disabled = false;
                amaVerifyBtn.textContent = 'Verify & continue to Step 2';
            }
        });
    }

    const amaManualBtn = document.getElementById('ama-manual-btn');
    if (amaManualBtn) {
        amaManualBtn.addEventListener('click', async () => {
            showAmaVerifyError('');
            const amaNumber = document.getElementById('ama_verify_number')?.value?.trim() || '';
            const lastName = document.getElementById('ama_verify_last_name')?.value?.trim() || '';
            const firstName = document.getElementById('ama_manual_first_name')?.value?.trim() || '';
            const expiration = document.getElementById('ama_manual_expiration')?.value?.trim() || '';
            if (!amaNumber || !lastName) {
                showAmaVerifyError('AMA number and last name are required.');
                return;
            }
            if (!firstName || !expiration) {
                showAmaVerifyError('First name and AMA expiration are required when lookup is down.');
                return;
            }
            amaManualBtn.disabled = true;
            const body = new FormData();
            body.append('csrf_token', form.querySelector('[name="csrf_token"]').value);
            body.append('ama_number', amaNumber);
            body.append('last_name', lastName);
            body.append('first_name', firstName);
            body.append('ama_expiration', expiration);
            body.append('manual_continue', '1');
            try {
                const res = await fetch(cfg.amaVerifyUrl, { method: 'POST', body });
                const json = await res.json();
                if (!json.ok) {
                    showAmaVerifyError(json.error || 'Could not continue with that expiration.');
                    amaManualBtn.disabled = false;
                    return;
                }
                revealApplicationStep(json.data || {});
            } catch (err) {
                showAmaVerifyError('Network error. Try again.');
                amaManualBtn.disabled = false;
            }
        });
    }

    // Signature pad — defer sizing until the canvas is visible (step 2 may start hidden).
    let resizeSignatureCanvas = null;
    if (signatureCanvas && signatureCanvas.getContext) {
        const ctx = signatureCanvas.getContext('2d');
        let drawing = false;

        resizeSignatureCanvas = function () {
            const ratio = window.devicePixelRatio || 1;
            const rect = signatureCanvas.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) {
                return;
            }
            signatureCanvas.width = Math.floor(rect.width * ratio);
            signatureCanvas.height = Math.floor(rect.height * ratio);
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.scale(ratio, ratio);
            ctx.lineWidth = 2;
            ctx.lineCap = 'round';
            ctx.strokeStyle = '#000';
        };

        function pos(e) {
            const rect = signatureCanvas.getBoundingClientRect();
            const clientX = e.touches ? e.touches[0].clientX : e.clientX;
            const clientY = e.touches ? e.touches[0].clientY : e.clientY;
            return { x: clientX - rect.left, y: clientY - rect.top };
        }

        function start(e) {
            drawing = true;
            const p = pos(e);
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            e.preventDefault();
        }

        function move(e) {
            if (!drawing) return;
            const p = pos(e);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            e.preventDefault();
        }

        function end() {
            if (!drawing) return;
            drawing = false;
            if (signatureData) {
                signatureData.value = signatureCanvas.toDataURL('image/png');
            }
            signatureCanvas.classList.remove('is-invalid');
        }

        window.addEventListener('resize', resizeSignatureCanvas);
        if (applyStep2 && typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(() => resizeSignatureCanvas());
            observer.observe(applyStep2);
        }
        requestAnimationFrame(() => resizeSignatureCanvas());

        signatureCanvas.addEventListener('mousedown', start);
        signatureCanvas.addEventListener('mousemove', move);
        signatureCanvas.addEventListener('mouseup', end);
        signatureCanvas.addEventListener('mouseleave', end);
        signatureCanvas.addEventListener('touchstart', start, { passive: false });
        signatureCanvas.addEventListener('touchmove', move, { passive: false });
        signatureCanvas.addEventListener('touchend', end);

        if (signatureClear) {
            signatureClear.addEventListener('click', () => {
                const rect = signatureCanvas.getBoundingClientRect();
                ctx.clearRect(0, 0, rect.width, rect.height);
                if (signatureData) {
                    signatureData.value = '';
                }
            });
        }
    }

    form.querySelectorAll('[name="application_kind"]').forEach((el) => {
        el.addEventListener('change', () => {
            updateBadgeRequirement();
            refreshQuote();
        });
    });
    form.membership_type_slot.addEventListener('change', refreshQuote);
    form.coupon_code.addEventListener('blur', refreshQuote);
    if (form.email) {
        form.email.addEventListener('blur', refreshQuote);
    }
    updateBadgeRequirement();

    if (cfg.amaVerified && cfg.renewalOpen) {
        configureApplicationKind(!!cfg.renewalEligible, cfg.renewalMessage || '');
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        showErrors(null, null);
        paymentErrors.textContent = '';

        if (!amaVerified) {
            showAmaVerifyError('Verify your AMA membership before continuing.');
            document.getElementById('ama-gate-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }

        const clientErrors = {};
        if (!form.trust_attestation || !form.trust_attestation.checked) {
            clientErrors.trust_attestation = 'You must certify that you have completed TRUST.';
        }
        if (!signatureData || !signatureData.value) {
            clientErrors.signature = 'Please sign the application.';
        }
        if (Object.keys(clientErrors).length > 0) {
            showErrors(clientErrors, null);
            return;
        }

        if (pendingClientSecret && stripe && elements) {
            submitBtn.disabled = true;
            const { error } = await stripe.confirmPayment({
                elements,
                confirmParams: {
                    return_url: pendingConfirmUrl,
                },
                redirect: 'if_required',
            });
            if (error) {
                paymentErrors.textContent = error.message || 'Payment failed.';
                submitBtn.disabled = false;
                return;
            }
            window.location.href = pendingConfirmUrl;
            return;
        }

        submitBtn.disabled = true;

        const body = new FormData(form);
        body.set('application_kind', getKind());

        let submitJson;
        try {
            const res = await fetch(cfg.submitUrl, { method: 'POST', body });
            submitJson = await res.json();
        } catch (err) {
            showErrors(null, 'Network error. Try again.');
            submitBtn.disabled = false;
            return;
        }

        if (!submitJson.ok) {
            showErrors(submitJson.errors, submitJson.error);
            submitBtn.disabled = false;
            return;
        }

        const confirmUrl = new URL('apply_confirm.php', window.location.href);
        if (window.location.pathname.replace(/\/$/, '').endsWith('/apply')) {
            confirmUrl.pathname = window.location.pathname.replace(/\/apply\/?$/, '/apply/confirm');
        }
        confirmUrl.searchParams.set('id', String(submitJson.application_id));
        confirmUrl.searchParams.set('token', submitJson.confirmation_token);
        pendingConfirmUrl = confirmUrl.href;

        if (submitJson.waive_payment || !submitJson.client_secret) {
            window.location.href = confirmUrl.href;
            return;
        }

        pendingClientSecret = submitJson.client_secret;
        const mounted = await mountPaymentElement(submitJson.client_secret);
        if (!mounted) {
            submitBtn.disabled = false;
            return;
        }
        submitBtn.textContent = 'Complete payment';
        submitBtn.disabled = false;
        paymentCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
})();
