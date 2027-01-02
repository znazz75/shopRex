<?php
/**
 * The box somebody ticks to agree to the newsletter. Included by the forms at the bottom of the
 * page, for registering and in the customer's account. Never ticked beforehand: an agreement
 * only counts if somebody gives it.
 *
 * @var string $consentId Id of the box, different for every form on a page
 * @var bool $consentRequired Whether the form can't be sent without it
 */
?>
<div class="form-check small mb-3"><input class="form-check-input" type="checkbox" id="<?= e($consentId) ?>" name="newsletter_consent" value="1" <?= $consentRequired ? 'required' : '' ?>><label class="form-check-label" for="<?= e($consentId) ?>"><?= strtr(e(__('newsletter.consent')), ['{privacy}' => '<a href="' . e(rtrim(SITE_URL, '/')) . '/page/privacy-policy" target="_blank">' . e(__('newsletter.privacy')) . newWindowHint() . '</a>']) ?></label></div>
