<?php // Hidden fields carried from step to step: token, slugs and (optionally) the operations or grid cells. ?>
<?php if (class_exists('\AtomFramework\Services\CsrfService')) { ?>
  <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>
<?php } ?>
<?php foreach ($sf_data->getRaw('slugs') as $slug) { ?>
  <input type="hidden" name="slugs[]" value="<?php echo esc_entities($slug); ?>">
<?php } ?>
<?php
// Lists post as name[], keyed arrays (grid cells) as name[key][key].
$carry = function (string $name, $value) use (&$carry) {
    if (is_string($value)) {
        echo '<input type="hidden" name="'.esc_entities($name).'" value="'.esc_entities($value).'">'."\n";
    } elseif (is_array($value)) {
        $isList = array_keys($value) === range(0, count($value) - 1);
        foreach ($value as $key => $item) {
            if ($isList && is_string($item)) {
                $carry($name.'[]', $item);
            } elseif (!$isList) {
                $carry($name.'['.$key.']', $item);
            }
        }
    }
};
foreach ($sf_data->getRaw('values') as $name => $value) {
    $carry((string) $name, $value);
}
?>
