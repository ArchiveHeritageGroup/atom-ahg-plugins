# ahgRightsPlugin

Comprehensive Rights Management for AtoM 2.10 Laravel Rebuild

## Features

- **PREMIS Rights Basis**: Copyright, License, Statute, Donor, Policy
- **RightsStatements.org**: Full vocabulary integration
- **Creative Commons**: License selector with all CC variants
- **Traditional Knowledge Labels**: Local Contexts TK and BC labels
- **Embargoes**: Time-based restrictions with auto-release
- **Orphan Works**: Due diligence tracking and documentation
- **Territory Restrictions**: GDPR/geographic access control
- **Access Derivatives**: Watermarking and resolution controls
- **Centralized View**: Integrates with ahgDisplayPlugin

## Installation

```bash
# 1. Extract to plugins directory
tar -xzf ahgRightsPlugin.tar.gz -C /usr/share/nginx/archive/plugins/

# 2. Install database tables
php atom-framework/bin/install-plugin-schema.php --database=<database> --user=<user> --password=<password> --plugin=ahgRightsPlugin   # from the AtoM root; never a plain mysql < install.sql

# 3. Enable plugin in ProjectConfiguration.class.php
# Add 'ahgRightsPlugin' to the enabled plugins array

# 4. Clear cache
php symfony cc
```

## Integration with ahgDisplayPlugin

The plugin automatically integrates with ahgDisplayPlugin if installed:

1. Copy `DisplayRightsExtension.php` to ahgDisplayPlugin:
   ```bash
   cp /usr/share/nginx/archive/plugins/ahgRightsPlugin/lib/DisplayRightsExtension.php \
      /usr/share/nginx/archive/plugins/ahgDisplayPlugin/lib/
   ```

2. The DisplayService will automatically include rights data

3. Rights section appears in detail views

## Usage

### In Templates (ISAD/Museum)

Include the rights panel partial:
```php
<?php include_partial('rights/rightsPanel', ['resource' => $resource]); ?>
```

### Service API

```php
use Plugins\ahgRightsPlugin\Services\RightsService;

$service = RightsService::getInstance();

// Get rights for object (objects; getRightsForObjectAsArrays() for template arrays)
$rights = $service->getRightsForObject($objectId);

// Create or update a rights record with its granted rights (audited)
$id = $service->saveRightsRecord([
    'object_id' => $objectId,
    'basis' => 'copyright',
    'copyright_status' => 'copyrighted',
    'granted_rights' => [['act' => 'disseminate', 'restriction' => 'disallow', 'restriction_reason' => 'Donor request']],
], $userId);

// Delete a rights record (grants cascade; audited)
$service->deleteRightsRecord($id);

// Check access
$check = $service->checkAccess($objectId, $userId);

// Embargo
$embargoId = $service->createEmbargo([
    'object_id' => $objectId,
    'embargo_type' => 'full',
    'reason' => 'donor_restriction',
    'end_date' => '2025-12-31',
    'auto_release' => 1,
]);
$service->liftEmbargo($embargoId, 'Agreement ended', $userId);

// Assign TK Label
$service->assignTkLabel($objectId, $labelId, [
    'community_name' => 'Example Community',
    'custom_text' => 'Traditional knowledge holder',
]);
```

## Database Tables

| Table | Description |
|-------|-------------|
| `rights_statement` | RightsStatements.org vocabulary |
| `rights_cc_license` | Creative Commons licenses |
| `rights_tk_label` | Traditional Knowledge labels |
| `rights_record` | Main rights records |
| `rights_grant` / `rights_grant_i18n` | Granted rights (PREMIS acts) and their restriction notes |
| `rights_embargo` | Embargo records |
| `rights_orphan_work` | Orphan work documentation |
| `rights_territory` | Territory restrictions |
| `rights_derivative_rule` / `rights_derivative_log` | Derivative rules and their log |
| `rights_embargo_log` | Embargo history |

Rights record changes are written to the audit trail (`ahg_audit_log`) when ahgAuditTrailPlugin is enabled.

## URLs

| URL | Description |
|-----|-------------|
| `/rights/:slug` | View rights for object |
| `/rights/:slug/add` | Add rights record |
| `/rights/:slug/edit/:id` | Edit rights record |
| `/rights/admin` | Admin dashboard |
| `/api/rights/check/:id` | API: Check access |

## South African Compliance

- **PAIA**: Public access request integration
- **POPIA**: Privacy-aware access controls
- **Copyright Act**: Local jurisdiction support

## License

GNU Affero General Public License v3.0
