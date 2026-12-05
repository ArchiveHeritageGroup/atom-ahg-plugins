<?php
/**
 * Map Block Template
 */
$title = $config['title'] ?? 'Our Locations';
// Config values go into style and script: keep only the shapes they should have.
$height = preg_match('/^\d{2,4}(px|vh|rem|em|%)$/', (string) ($config['height'] ?? '')) ? $config['height'] : '400px';
$zoom = max(1, min(19, (int) ($config['zoom'] ?? 10)));
$locations = $data ?? [];

$mapId = 'map-' . uniqid();
?>

<?php if (!empty($title)): ?>
  <h2 class="h4 mb-4"><?php echo esc_entities($title) ?></h2>
<?php endif ?>

<?php if (empty($locations)): ?>
  <p class="text-muted">No locations with coordinates available.</p>
<?php else: ?>
  <div id="<?php echo $mapId ?>" data-ahg-style="height: <?php echo $height ?>;" class="rounded border"></div>
  
  <link rel="stylesheet" href="/plugins/ahgCorePlugin/web/css/vendor/leaflet.min.css" />
  <script src="/plugins/ahgCorePlugin/web/js/vendor/leaflet.min.js"></script>
  
  <script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
  (function() {
      const locations = <?php echo json_encode($locations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      // Names and addresses are typed by users: escape them for the popup HTML.
      const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
      
      if (locations.length === 0) return;
      
      // Calculate center from locations
      const lats = locations.map(l => parseFloat(l.latitude));
      const lngs = locations.map(l => parseFloat(l.longitude));
      const centerLat = lats.reduce((a, b) => a + b, 0) / lats.length;
      const centerLng = lngs.reduce((a, b) => a + b, 0) / lngs.length;
      
      const map = L.map('<?php echo $mapId ?>').setView([centerLat, centerLng], <?php echo $zoom ?>);
      
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; OpenStreetMap contributors'
      }).addTo(map);
      
      locations.forEach(loc => {
          const marker = L.marker([loc.latitude, loc.longitude]).addTo(map);
          const popup = `
              <strong>${esc(loc.name)}</strong><br>
              ${esc(loc.street_address)} ${esc(loc.city)}<br>
              <a href="/repository/${encodeURIComponent(loc.slug || '')}">View Repository</a>
          `;
          marker.bindPopup(popup);
      });
      
      // Fit bounds if multiple locations
      if (locations.length > 1) {
          const bounds = L.latLngBounds(locations.map(l => [l.latitude, l.longitude]));
          map.fitBounds(bounds, { padding: [20, 20] });
      }
  })();
  </script>
<?php endif ?>
