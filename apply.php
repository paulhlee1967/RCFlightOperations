<?php
/**
 * apply.php — Public membership application form (Stripe + AMA verification).
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/membership_application.php';
require_once __DIR__ . '/includes/stripe_config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_GET['reset_ama']) && (string) $_GET['reset_ama'] === '1') {
    membership_application_ama_clear_session();
    header('Location: apply.php');
    exit;
}

$flightopsCspOptions = ['stripe' => true];
$noNav = true;
$baseHref = '/';
$pageTitle = 'Membership Application';

$context = membership_application_context($pdo);
$stripeCfg = stripe_load_config($pdo);
$stripeConfigured = stripe_is_configured($pdo);
$renewalYear = (int) $context['renewal_year'];
$amaSession = membership_application_ama_get_session();
$amaVerified = $amaSession !== null;
$amaMinExpiryLabel = membership_application_ama_minimum_expiry_label($pdo);
$amaMinExpiryYmd = membership_application_ama_minimum_expiry_ymd($pdo);
$amaMinExpiryLong = formatDate($amaMinExpiryYmd, 'F j, Y');
$amaMinExpiryYear = (int) substr($amaMinExpiryYmd, 0, 4);
$amaEnrollUrl = 'https://www.modelaircraft.org/membership/enroll';
$faaRegisterUrl = 'https://faadronezone.faa.gov/';
$trustExamUrl = 'https://trust.modelaircraft.org/';
$amaPrefill = [
    'first_name'     => $amaSession['first_name'] ?? '',
    'last_name'      => $amaSession['last_name'] ?? '',
    'ama_number'     => $amaSession['ama_number'] ?? '',
    'ama_expiration' => $amaSession['ama_expiration_mdy'] ?? membership_application_ymd_to_mdy($amaSession['ama_expiration_ymd'] ?? null),
];
$clubPrefill = membership_application_normalize_club_prefill(
    is_array($amaSession['club_prefill'] ?? null) ? $amaSession['club_prefill'] : null
);
$renewalEligible = $amaVerified && !empty($amaSession['renewal_eligible']);
$renewalEligibleMessage = (string) ($amaSession['renewal_eligible_message'] ?? '');
$complimentaryMember = $amaVerified && !empty($amaSession['complimentary_member']);
$complimentaryMemberDetail = (string) ($amaSession['complimentary_member_detail'] ?? '');
$prefillState = $clubPrefill['address_state'] !== '' ? $clubPrefill['address_state'] : 'CA';
$prefillMembershipSlot = $clubPrefill['membership_type_slot'];

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/csp_nonce.php';
?>

<style<?= csp_nonce_attr() ?>>
.apply-preflight-item {
    border: 1px solid color-mix(in srgb, var(--club-primary) 22%, transparent);
    border-radius: 12px;
    padding: 1rem 1.1rem;
    height: 100%;
    background: #fff;
}
.apply-preflight-check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.35rem;
    height: 1.35rem;
    border-radius: 50%;
    background: color-mix(in srgb, var(--club-success) 16%, #fff);
    color: var(--club-success);
    font-size: 0.8rem;
    font-weight: 700;
    flex-shrink: 0;
}
.apply-preflight-link {
    color: var(--club-primary);
    text-decoration: none;
    font-weight: 500;
}
.apply-preflight-link:hover {
    color: var(--club-primary-dark);
    text-decoration: underline;
}
.apply-preflight-deadline {
    border: 1px solid color-mix(in srgb, var(--club-warning) 35%, var(--club-border));
    border-radius: 14px;
    padding: 1rem 1.25rem;
    background: color-mix(in srgb, var(--club-warning) 14%, var(--club-bg));
}
.apply-preflight-deadline-date {
    color: var(--club-text);
    font-size: clamp(1.25rem, 2.5vw, 1.65rem);
    font-weight: 700;
    line-height: 1.2;
}
.apply-preflight-verify {
    border: 1px solid var(--club-border);
    border-radius: 12px;
    padding: 1.25rem 1.35rem;
    background: var(--club-card);
}
#signature-pad.is-invalid {
    border-color: var(--bs-danger) !important;
    box-shadow: 0 0 0 0.2rem rgba(var(--bs-danger-rgb), 0.25);
}
</style>

<div class="row justify-content-center">
    <div class="col-12 col-lg-10 col-xl-9">
        <div class="text-center mb-4">
            <h1 class="h2" style="color: var(--club-primary);"><?= h($theme['name'] ?? 'PVMAC') ?></h1>
            <h2 class="h4">Membership Application</h2>
            <p class="text-muted mb-0">One membership submission per applicant. Current AMA membership is required. All pilots must complete TRUST and follow FAA registration rules.</p>
        </div>

        <?php if (!$stripeConfigured): ?>
        <div class="alert alert-warning">Online payment is not configured yet. Complimentary members may still apply without payment.</div>
        <?php endif; ?>

        <?php if ($complimentaryMember): ?>
        <div class="alert alert-success">Our records show complimentary membership<?= $complimentaryMemberDetail !== '' ? ' (' . h($complimentaryMemberDetail) . ')' : '' ?> — no online payment will be required.</div>
        <?php endif; ?>

        <form id="membership-apply-form" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <div class="card mb-3" id="ama-gate-card">
                <div class="card-header fw-semibold">Step 1 — Pre-flight checklist &amp; AMA verification</div>
                <div class="card-body">
                    <h3 class="h5 fw-bold mb-1">Pre-Flight Membership Checklist</h3>
                    <p class="small mb-3" style="color: color-mix(in srgb, var(--club-text) 82%, var(--club-muted));">
                        Please complete these items before continuing with your <?= h($theme['name'] ?? 'PVMAC') ?> membership application.
                    </p>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="apply-preflight-item">
                                <div class="d-flex gap-2">
                                    <span class="apply-preflight-check" aria-hidden="true">✓</span>
                                    <div>
                                        <div class="fw-semibold">Active Full AMA Open Membership</div>
                                        <p class="small mb-0 mt-1" style="color: color-mix(in srgb, var(--club-text) 80%, var(--club-muted));">
                                            AMA Park Pilot, Temporary, and Trial memberships do <strong>not</strong> qualify for club membership.
                                        </p>
                                        <p class="small mb-0 mt-2">
                                            <a href="<?= h($amaEnrollUrl) ?>" class="apply-preflight-link" target="_blank" rel="noopener noreferrer">
                                                Join or renew AMA membership ↗
                                            </a>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="apply-preflight-item">
                                <div class="d-flex gap-2">
                                    <span class="apply-preflight-check" aria-hidden="true">✓</span>
                                    <div>
                                        <div class="fw-semibold">FAA TRUST &amp; recreational registration</div>
                                        <p class="small mb-0 mt-1" style="color: color-mix(in srgb, var(--club-text) 80%, var(--club-muted));">
                                            All pilots must complete TRUST. Aircraft over 250g (0.55 lbs) must be registered with the FAA and display the FAA number.
                                        </p>
                                        <p class="small mb-0 mt-2">
                                            <a href="<?= h($faaRegisterUrl) ?>" class="apply-preflight-link" target="_blank" rel="noopener noreferrer">
                                                Register your aircraft with the FAA (DroneZone) ↗
                                            </a>
                                        </p>
                                        <p class="small mb-0 mt-1">
                                            <a href="<?= h($trustExamUrl) ?>" class="apply-preflight-link" target="_blank" rel="noopener noreferrer">
                                                Take the TRUST safety test ↗
                                            </a>
                                        </p>
                                        <p class="small mb-0 mt-2" style="color: color-mix(in srgb, var(--club-text) 80%, var(--club-muted));">
                                            Certification is a required checkbox in the Terms &amp; signature section.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="apply-preflight-deadline text-center mb-4">
                        <div class="small fw-semibold mb-1">
                            Your AMA Open Membership must remain valid through
                        </div>
                        <div class="apply-preflight-deadline-date"><?= h($amaMinExpiryLong) ?></div>
                        <p class="small mb-0 mt-2" style="color: color-mix(in srgb, var(--club-text) 82%, var(--club-muted));">
                            If your AMA membership expires before this date, you will not be able to complete your
                            <?= (int) $amaMinExpiryYear ?> <?= h($theme['name'] ?? 'PVMAC') ?> membership application.
                        </p>
                    </div>

                    <div class="apply-preflight-verify">
                        <h4 class="h6 fw-bold mb-1">Verify your AMA membership</h4>
                        <p class="small mb-3" style="color: color-mix(in srgb, var(--club-text) 82%, var(--club-muted));">
                            Enter your <strong>last name</strong> and <strong>AMA number</strong> to continue to Step 2.
                            Your AMA must be valid through at least <strong><?= h($amaMinExpiryLabel) ?></strong>.
                        </p>
                        <div id="ama-gate-form" class="<?= $amaVerified ? 'd-none' : '' ?>">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="ama_verify_number">AMA # <span class="text-danger">*</span></label>
                                    <input type="text" id="ama_verify_number" class="form-control" autocomplete="off">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="ama_verify_last_name">Last name (as on AMA card) <span class="text-danger">*</span></label>
                                    <input type="text" id="ama_verify_last_name" class="form-control" autocomplete="family-name">
                                </div>
                                <div class="col-12">
                                    <button type="button" class="btn btn-primary btn-lg w-100" id="ama-verify-btn">Verify &amp; continue to Step 2</button>
                                </div>
                            </div>
                            <div id="ama-verify-errors" class="alert alert-danger mt-3 mb-0 d-none" role="alert"></div>
                            <div id="ama-manual-panel" class="border rounded p-3 mt-3 d-none">
                                <p class="small mb-2"><strong>AMA lookup down; enter expiration manually.</strong> Use the date on your AMA card. First name must match your AMA card.</p>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="ama_manual_first_name">First name</label>
                                        <input type="text" id="ama_manual_first_name" class="form-control" autocomplete="given-name">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="ama_manual_expiration">AMA expiration (MM/DD/YYYY)</label>
                                        <input type="text" id="ama_manual_expiration" class="form-control js-date-us" placeholder="MM/DD/YYYY" inputmode="numeric" maxlength="10">
                                    </div>
                                    <div class="col-12">
                                        <button type="button" class="btn btn-outline-primary" id="ama-manual-btn">Continue with card expiration</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="ama-gate-success" class="<?= $amaVerified ? '' : 'd-none' ?>">
                            <div class="alert alert-success mb-2 py-2">
                                <strong>AMA membership verified.</strong>
                                <span id="ama-gate-success-name"><?= $amaVerified ? h($amaPrefill['first_name'] . ' ' . $amaPrefill['last_name']) : '' ?></span>
                                · AMA #<span id="ama-gate-success-number"><?= h($amaPrefill['ama_number']) ?></span>
                                · exp <span id="ama-gate-success-exp"><?= h($amaPrefill['ama_expiration']) ?></span>
                            </div>
                            <a href="apply.php?reset_ama=1" class="small">Use a different AMA number</a>
                        </div>
                    </div>
                </div>
            </div>

            <div id="apply-step-2" class="<?= $amaVerified ? '' : 'd-none' ?>">
            <div class="card mb-3">
                <div class="card-header fw-semibold">Applicant information</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">First name <span class="text-danger">*</span></label>
                            <input type="text" name="first_name" class="form-control bg-light" required readonly autocomplete="given-name" value="<?= h($amaPrefill['first_name']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle name</label>
                            <input type="text" name="middle_name" class="form-control" autocomplete="additional-name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last name <span class="text-danger">*</span></label>
                            <input type="text" name="last_name" class="form-control bg-light" required readonly autocomplete="family-name" value="<?= h($amaPrefill['last_name']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Street address <span class="text-danger">*</span></label>
                            <input type="text" name="address_street" class="form-control" required autocomplete="address-line1" value="<?= h($clubPrefill['address_street']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address line 2</label>
                            <input type="text" name="address_street2" class="form-control" autocomplete="address-line2" value="<?= h($clubPrefill['address_street2']) ?>">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">City <span class="text-danger">*</span></label>
                            <input type="text" name="address_city" class="form-control" required autocomplete="address-level2" value="<?= h($clubPrefill['address_city']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">State <span class="text-danger">*</span></label>
                            <input type="text" name="address_state" class="form-control" value="<?= h($prefillState) ?>" required autocomplete="address-level1">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">ZIP <span class="text-danger">*</span></label>
                            <input type="text" name="address_postal_code" class="form-control" required autocomplete="postal-code" value="<?= h($clubPrefill['address_postal_code']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Phone <span class="text-danger">*</span></label>
                            <input type="tel" name="phone" class="form-control js-phone-us" required autocomplete="tel" placeholder="(555) 123-4567" inputmode="tel" maxlength="14" value="<?= h($clubPrefill['phone']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" required autocomplete="email" value="<?= h($clubPrefill['email']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date of birth <span class="text-danger">*</span></label>
                            <input type="text" name="birthday" class="form-control js-date-us" required placeholder="MM/DD/YYYY" inputmode="numeric" autocomplete="bday" maxlength="10" value="<?= h($clubPrefill['birthday']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Emergency contact</label>
                            <input type="text" name="emergency_contact_name" class="form-control" value="<?= h($clubPrefill['emergency_contact_name']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Relationship</label>
                            <input type="text" name="emergency_contact_relationship" class="form-control" placeholder="Spouse, parent, etc." value="<?= h($clubPrefill['emergency_contact_relationship']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Emergency phone</label>
                            <input type="tel" name="emergency_contact_phone" class="form-control js-phone-us" placeholder="(555) 123-4567" inputmode="tel" maxlength="14" value="<?= h($clubPrefill['emergency_contact_phone']) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3" style="border-color: var(--club-primary);">
                <div class="card-body text-center">
                    <h3 class="h5 fw-bold mb-1" style="color: var(--club-primary);">Membership fees are non-refundable</h3>
                    <p class="mb-1">Membership expires December 31, <?= (int) $renewalYear ?></p>
                    <p class="small text-muted mb-2">All fees and requirements subject to change without notice.</p>
                    <p class="mb-0 fw-bold py-2 px-2 rounded" style="background: var(--club-primary); color: var(--club-on-primary);">All transaction fees are passed to the applicant</p>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold">Membership type</div>
                <div class="card-body">
                    <div class="mb-3" id="application-kind-group">
                        <?php if ($context['renewal_open']): ?>
                        <div id="renewal-eligibility-notice" class="alert alert-warning py-2 small mb-2<?= ($amaVerified && !$renewalEligible) ? '' : ' d-none' ?>" role="status">
                            <?= h($renewalEligibleMessage !== '' ? $renewalEligibleMessage : 'Select New member to apply.') ?>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="application_kind" id="kind_renewal" value="renewal"
                                <?= ($amaVerified ? $renewalEligible : true) ? ' checked' : '' ?>
                                <?= ($amaVerified && !$renewalEligible) ? ' disabled' : '' ?>>
                            <label class="form-check-label" for="kind_renewal">Renewal</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="application_kind" id="kind_new" value="new"
                                <?= ($amaVerified && !$renewalEligible) ? ' checked' : '' ?>>
                            <label class="form-check-label" for="kind_new">New member</label>
                        </div>
                        <?php else: ?>
                        <input type="hidden" name="application_kind" value="new">
                        <p class="mb-0 text-muted">New member applications (renewal period opens later in the year).</p>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Membership type <span class="text-danger">*</span></label>
                        <select name="membership_type_slot" id="membership_type_slot" class="form-select" required>
                            <option value="">— Select —</option>
                            <?php foreach ($context['membership_types'] as $type): ?>
                            <option value="<?= (int) $type['slot'] ?>"<?= ((string) (int) $type['slot'] === $prefillMembershipSlot) ? ' selected' : '' ?>><?= h($type['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" style="color: var(--club-primary);">Children, students, or youth under 18 must be accompanied by a parent or legal guardian at the flying field.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Discount code (if you have one)</label>
                        <input type="text" name="coupon_code" id="coupon_code" class="form-control text-uppercase" autocomplete="off">
                    </div>

                    <div id="fee-summary" class="border rounded p-3 bg-light d-none">
                        <div id="fee-complimentary" class="alert alert-success py-2 small d-none mb-2"></div>
                        <div id="fee-discount-msg" class="alert py-2 small d-none mb-2"></div>
                        <div class="d-flex justify-content-between"><span>Membership dues</span><span id="fee-dues">—</span></div>
                        <div class="d-flex justify-content-between"><span>Initiation fee</span><span id="fee-initiation">—</span></div>
                        <div id="fee-discount-row" class="d-flex justify-content-between text-success d-none"><span id="fee-discount-label">Discount</span><span id="fee-discount">—</span></div>
                        <div class="d-flex justify-content-between"><span>Processing fee</span><span id="fee-processing">—</span></div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between fw-bold"><span>Total</span><span id="fee-total">—</span></div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold">AMA &amp; TRUST</div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">AMA # <span class="text-danger">*</span></label>
                            <input type="text" name="ama_number" class="form-control bg-light" required readonly value="<?= h($amaPrefill['ama_number']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">AMA expiration <span class="text-danger">*</span></label>
                            <input type="text" name="ama_expiration" class="form-control bg-light" required readonly value="<?= h($amaPrefill['ama_expiration']) ?>">
                        </div>
                    </div>

                    <h3 class="h6 fw-semibold mb-1">FAA Recreational Registration</h3>
                    <p class="small mb-2" style="color: color-mix(in srgb, var(--club-text) 82%, var(--club-muted));">
                        Federal law requires pilots operating any aircraft weighing over 250g (0.55 lbs) to register
                        with the FAA via DroneZone and display their FAA number on their aircraft.
                    </p>
                    <ul class="small mb-0 ps-3">
                        <li class="mb-2">
                            <a href="<?= h($faaRegisterUrl) ?>" class="apply-preflight-link" target="_blank" rel="noopener noreferrer">
                                Register your aircraft with the FAA (DroneZone) ↗
                            </a>
                        </li>
                        <li>
                            Take the TRUST safety test — free, about 15–30 minutes. Print or save your completion
                            certificate and keep it with you when you fly. Certificates cannot be reissued; if yours
                            is lost, retake the test to get a new one.
                            <a href="<?= h($trustExamUrl) ?>" class="apply-preflight-link d-inline" target="_blank" rel="noopener noreferrer">
                                trust.modelaircraft.org ↗
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold">Uploads</div>
                <div class="card-body">
                    <div id="badge-photo-wrap">
                        <label class="form-label">Badge photo (.jpg, .png) <span class="text-danger" id="badge-required-star">*</span></label>
                        <div id="badge-photo-existing" class="mb-2<?= $clubPrefill['badge_photo_url'] !== '' ? '' : ' d-none' ?>">
                            <?php if ($clubPrefill['badge_photo_url'] !== ''): ?>
                            <img id="badge-photo-preview" src="<?= h($clubPrefill['badge_photo_url']) ?>" alt="Current badge photo" class="img-thumbnail d-block" style="max-width:120px;max-height:120px;object-fit:cover;">
                            <?php else: ?>
                            <img id="badge-photo-preview" src="" alt="Current badge photo" class="img-thumbnail d-block" style="max-width:120px;max-height:120px;object-fit:cover;">
                            <?php endif; ?>
                            <div class="form-text" id="badge-photo-existing-help">On file — leave blank to keep this photo, or upload a new one.</div>
                        </div>
                        <input type="file" name="badge_photo" id="badge_photo" class="form-control" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                        <div class="form-text" id="badge-photo-help">Full face in color — printed on your membership card. Max 5 MB.</div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold">Optional email notifications</div>
                <div class="card-body">
                    <p class="small text-muted mb-3">
                        Both options are optional. Checking a box opts you in through this application; leaving it
                        unchecked means we will not add you for that type of email here.
                    </p>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="email_opt_in_club_events" value="1" id="email_opt_in_club_events">
                        <label class="form-check-label" for="email_opt_in_club_events">
                            <strong>Club events &amp; announcements</strong>
                        </label>
                        <div class="form-text ms-4">
                            Fly-ins, meetings, field updates, and other club notices sent occasionally throughout the year.
                            (This is not a newsletter — we do not publish one at this time.)
                            If you already receive club emails from our website sign-up, leaving this unchecked does
                            <strong>not</strong> remove you — use the unsubscribe link in those messages if you want to stop.
                        </div>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="email_opt_in_expiry_reminders" value="1" id="email_opt_in_expiry_reminders">
                        <label class="form-check-label" for="email_opt_in_expiry_reminders">
                            <strong>AMA expiration reminders</strong>
                        </label>
                        <div class="form-text ms-4">
                            A reminder when your AMA membership is approaching its expiration date.
                            Each reminder includes its own opt-out link and is separate from club event emails.
                            If you leave this unchecked, we will not send you these reminders (and will opt you out if you
                            were previously receiving them).
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold">Terms &amp; signature</div>
                <div class="card-body">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="trust_attestation" value="1" id="trust_attestation" required>
                        <label class="form-check-label" for="trust_attestation">
                            <strong>FAA TRUST Compliance (Required for ALL Pilots)</strong>
                            <span class="d-block mt-1 fw-normal">
                                I certify that I have passed The Recreational UAS Safety Test (TRUST) as mandated by the FAA,
                                and I agree to carry proof of completion whenever operating aircraft at the airfield.
                                (If applicant is under 18, parent/guardian must sign the membership agreement below.)
                            </span>
                        </label>
                        <div class="invalid-feedback">You must certify that you have completed TRUST.</div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="terms" value="1" id="terms" required>
                        <label class="form-check-label" for="terms">
                            I agree to comply with all club rules and regulations as defined by the PVMAC and the PVMAC
                            <a href="https://www.pvmac.com/bylaws" target="_blank" rel="noopener noreferrer">bylaws</a>
                            and conditions as set forth by the contract for Prado Airpark. I further agree to comply with
                            all AMA (Academy of Model Aeronautics) rules and regulations and FAA drone regulations.
                            Copies of the rules, regulations, and bylaws are available on the PVMAC website
                            (<a href="https://www.pvmac.com" target="_blank" rel="noopener noreferrer">www.pvmac.com</a>).
                            Click the links below to review these documents:
                            <a href="https://www.pvmac.com/rules" target="_blank" rel="noopener noreferrer">Club rules</a>
                            ·
                            <a href="https://www.pvmac.com/bylaws" target="_blank" rel="noopener noreferrer">Bylaws</a>
                        </label>
                        <div class="invalid-feedback">You must agree to the club terms.</div>
                    </div>
                    <label class="form-label">Signature <span class="text-danger">*</span></label>
                    <canvas id="signature-pad" class="border rounded bg-white w-100" style="height:120px; touch-action:none;" tabindex="-1"></canvas>
                    <div class="invalid-feedback">Please sign the application.</div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="signature-clear">Clear signature</button>
                    <input type="hidden" name="signature_data" id="signature_data">
                </div>
            </div>

            <div class="card mb-3" id="payment-card">
                <div class="card-header fw-semibold">Payment</div>
                <div class="card-body">
                    <p id="payment-placeholder" class="text-muted mb-3<?= $stripeConfigured ? '' : ' text-warning' ?>">
                        <?php if ($stripeConfigured): ?>
                        Card details appear here after you click <strong>Submit application</strong> below (your form is validated first).
                        <?php else: ?>
                        Online payment is not configured yet — add Stripe keys under Administration → System → Payments.
                        <?php endif; ?>
                    </p>
                    <div id="payment-element" class="d-none"></div>
                    <div id="payment-errors" class="text-danger small mt-2" role="alert"></div>
                </div>
            </div>

            <div id="form-errors" class="alert alert-danger d-none" role="alert"></div>

            <div class="d-grid gap-2 mb-5">
                <button type="submit" class="btn btn-danger btn-lg" id="submit-btn">Submit application</button>
            </div>
            </div><!-- /#apply-step-2 -->
        </form>
    </div>
</div>

<script nonce="<?= h(flightops_csp_nonce()) ?>">
window.MEMBERSHIP_APPLY = {
    stripePublishableKey: <?= json_encode($stripeCfg['publishable_key'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    quoteUrl: 'api_membership_quote.php',
    submitUrl: 'api_membership_submit.php',
    amaVerifyUrl: 'api_verify_ama_public.php',
    confirmBase: 'apply_confirm.php',
    renewalOpen: <?= $context['renewal_open'] ? 'true' : 'false' ?>,
    amaVerified: <?= $amaVerified ? 'true' : 'false' ?>,
    renewalEligible: <?= $renewalEligible ? 'true' : 'false' ?>,
    renewalMessage: <?= json_encode($renewalEligibleMessage, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    amaMinExpiryYmd: <?= json_encode($amaMinExpiryYmd, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    amaMinExpiryLabel: <?= json_encode($amaMinExpiryLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    clubPrefill: <?= json_encode($clubPrefill, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>
};
</script>
<script src="https://js.stripe.com/v3/"></script>
<script src="js/membership_apply.js" nonce="<?= h(flightops_csp_nonce()) ?>"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
