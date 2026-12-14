<?php
/**
 * Contact information view for authority records
 */

use AtomFramework\Extensions\Contact\Repositories\ContactInformationRepository;

// Contact details are provided by ahgContactPlugin. If that plugin is not
// enabled its repository class is not autoloaded - skip the section instead of
// fataling the whole authority record page.
if (!class_exists(ContactInformationRepository::class)) {
    return;
}

// A person's or family's contact details are personal information (POPIA):
// only editors and administrators see them. Organisations keep showing their
// public contact details to everyone. A record with no entity type set is
// treated as personal, since it may well be a person.
$isPersonal = QubitTerm::CORPORATE_BODY_ID !== (int) $resource->entityTypeId;
if ($isPersonal && !sfContext::getInstance()->getUser()->hasCredential(['administrator', 'editor'], false)) {
    return;
}

$contactRepo = new ContactInformationRepository();
$contacts = $contactRepo->getByActorId($resource->id);

if ($contacts->isEmpty()) {
    return;
}
?>

<?php foreach ($contacts as $contact): ?>
  <?php if ($contact->contact_person): ?>
    <?php echo render_show(__('Contact person'), esc_specialchars($contact->contact_person)); ?>
  <?php endif; ?>

  <?php 
  $addressParts = array_filter([
      $contact->street_address,
      $contact->city,
      $contact->region,
      $contact->postal_code,
      $contact->country_code
  ]);
  if (!empty($addressParts)): ?>
    <?php echo render_show(__('Address'), esc_specialchars(implode(', ', $addressParts))); ?>
  <?php endif; ?>

  <?php if ($contact->telephone): ?>
    <?php echo render_show(__('Telephone'), '<a href="tel:' . esc_specialchars($contact->telephone) . '">' . esc_specialchars($contact->telephone) . '</a>'); ?>
  <?php endif; ?>

  <?php if ($contact->fax): ?>
    <?php echo render_show(__('Fax'), esc_specialchars($contact->fax)); ?>
  <?php endif; ?>

  <?php if ($contact->email): ?>
    <?php echo render_show(__('Email'), '<a href="mailto:' . esc_specialchars($contact->email) . '">' . esc_specialchars($contact->email) . '</a>'); ?>
  <?php endif; ?>

  <?php if ($contact->website): ?>
    <?php echo render_show(__('Website'), '<a href="' . esc_specialchars($contact->website) . '" target="_blank" rel="noopener">' . esc_specialchars($contact->website) . ' <i class="fas fa-external-link-alt fa-xs"></i></a>'); ?>
  <?php endif; ?>

  <?php if ($contact->note): ?>
    <?php echo render_show(__('Note'), nl2br(esc_specialchars($contact->note))); ?>
  <?php endif; ?>

  <?php if ($contact->primary_contact): ?>
    <?php echo render_show(__('Primary contact'), '<span class="badge bg-success">' . __('Yes') . '</span>'); ?>
  <?php endif; ?>

  <?php if ($contacts->count() > 1 && $contact !== $contacts->last()): ?>
    <hr class="my-3">
  <?php endif; ?>
<?php endforeach; ?>
