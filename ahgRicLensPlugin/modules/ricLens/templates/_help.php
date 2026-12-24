<?php
/* In-page help for the lens screens. The full guide is docs/contextual-lenses-user-guide.md. */
$topics = [
    'what' => ['What a lens is', 'A search finds records by their words. A lens finds what is connected: start from a body, a person, a place or a fonds, choose which relations to follow, which way and how far, and it keeps what that finds as one result. A lens changes nothing in the catalogue.'],
    'access' => ['Who sees what', 'Every run uses the reader\'s own rights. Drafts, embargoed, classified and otherwise restricted descriptions are never followed, counted or named, and neither is anything that can only be reached through them. Sharing a lens shares its title and rules, never a record: two people can run the same lens and rightly get different results. Editors and administrators make, change, share and delete lenses; anyone may run a lens shared with them.'],
    'relations' => ['Relations', 'Each relation reads from its subject to its object: the file was created by the council. Follow it as it reads, the other way, or either way. Relations are RiC-O 1.1 properties; AtoM data with no such property (for example "is the owner of", donors, rights, physical storage) is left out rather than guessed. Everything on this catalogue is documented and accepted: AtoM keeps no inferred or disputed relations, so a lens that counts only those follows nothing.'],
    'result' => ['Reading a result', '"Complete within what you may read" means nothing you may read was cut off; it does not mean the archive holds nothing more. "Partial" means a limit was reached, and says which. Entities kept only because the way to a selected one runs through them are marked "context". The picture draws the 150 entities nearest the start; the table lists them all and works with a keyboard and a screen reader.'],
    'again' => ['Results are checked again', 'A kept result names identifiers, not titles. Each time it is opened, everything in it is checked against your rights and the catalogue as it is now. If anything was withdrawn, embargoed, unpublished or changed since, none of it is shown: run the lens again. The checksum shows the kept manifest is intact; it is not a copy of the catalogue as it stood.'],
];
$show = $sf_data->getRaw('topics') ?? array_keys($topics);
?>
<details class="ric-lens-help card mb-3">
  <summary class="card-header"><?php echo __('Help: contextual lenses') ?></summary>
  <div class="card-body small">
    <?php foreach ($show as $key): ?>
      <?php if (isset($topics[$key])): ?>
        <h3 class="h6"><?php echo __($topics[$key][0]) ?></h3>
        <p><?php echo __($topics[$key][1]) ?></p>
      <?php endif ?>
    <?php endforeach ?>
  </div>
</details>
