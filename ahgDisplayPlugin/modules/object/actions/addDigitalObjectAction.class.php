<?php
use AtomExtensions\Services\AclService;
use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/*
 * This file is part of the Access to Memory (AtoM) software.
 * Modified by The AHG to include Universal Metadata Extraction
 */


/**
 * Digital Object add component with metadata extraction.
 */
class ObjectAddDigitalObjectAction extends AhgController
{

    protected $uploadedFilePath = null;

    public function execute($request)
    {
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        $this->resource = $this->getRoute()->resource;

        // Get repository to test upload limits
        if ($this->resource instanceof QubitInformationObject) {
            $this->repository = $this->resource->getRepository(['inherit' => true]);
        } elseif ($this->resource instanceof QubitActor) {
            $this->repository = $this->resource->getMaintainingRepository();
        }

        // Check that object exists and that it is not the root
        if (!isset($this->resource) || !isset($this->resource->parent)) {
            $this->forward404();
        }

        // Assemble resource description
        sfContext::getInstance()->getConfiguration()->loadHelpers(['Qubit']);

        if ($this->resource instanceof QubitActor) {
            $this->resourceDescription = render_title($this->resource);
        } elseif ($this->resource instanceof QubitInformationObject) {
            $this->resourceDescription = '';
            if (isset($this->resource->identifier)) {
                $this->resourceDescription .= $this->resource->identifier.' - ';
            }
            $this->resourceDescription .= render_title(new sfIsadPlugin($this->resource));
        }

        // Check if already exists a digital object
        if (null !== $digitalObject = $this->resource->getDigitalObject()) {
            $this->redirect([$digitalObject, 'module' => 'digitalobject', 'action' => 'edit']);
        }

        // Check user authorization
        if (!AclService::check($this->resource, 'update')) {
            AclService::forwardUnauthorized();
        }

        // Check if uploads are allowed
        if (!QubitDigitalObject::isUploadAllowed()) {
            AclService::forwardToSecureAction();
        }

        // Add form fields
        $this->addFields($request);

        // Process form
        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters(), $request->getFiles());
            if ($this->form->isValid()) {
                // BUG FIX #60: Preserve display_standard_id before save
                // The Propel save() method can reset display_standard_id to default (ISAD)
                $preservedDisplayStandardId = null;
                if ($this->resource instanceof QubitInformationObject && isset($this->resource->displayStandardId)) {
                    $preservedDisplayStandardId = $this->resource->displayStandardId;
                }

                $this->processForm();

                // Dual-mode: PropelBridge available in both modes; Phase 4 will use CrudService
                if (class_exists('\\AtomFramework\\Services\\Write\\WriteServiceFactory')) {
                    $this->resource->save(); // PropelBridge; Phase 4 will use CrudService
                } else {
                    $this->resource->save();
                }

                // BUG FIX #60: Restore display_standard_id if it was changed during save
                if ($preservedDisplayStandardId !== null) {
                    $currentId = DB::table('information_object')
                        ->where('id', $this->resource->id)
                        ->value('display_standard_id');
                    if ($currentId != $preservedDisplayStandardId) {
                        DB::table('information_object')
                            ->where('id', $this->resource->id)
                            ->update(['display_standard_id' => $preservedDisplayStandardId]);
                    }
                }

                // Encrypt uploaded file if encryption is enabled
                if (class_exists('\\AtomFramework\\Core\\Security\\FileEncryptionService')
                    && \AtomFramework\Core\Security\FileEncryptionService::isEnabled()) {
                    try {
                        $do = $this->resource->getDigitalObject();
                        if ($do) {
                            \AtomFramework\Core\Security\FileEncryptionService::encryptDigitalObject($do->id);
                            \AtomFramework\Core\Security\FileEncryptionService::encryptDerivatives($do->id);
                        }
                    } catch (\Exception $e) {
                        error_log("Upload encryption error: " . $e->getMessage());
                    }
                }

                // Embedded metadata, in the background, unless switched off in AHG Settings (catalogue#324).
                $this->runMetadataBackground();

                if ($this->resource instanceof QubitInformationObject) {
                    $this->resource->updateXmlExports();
                }
                $this->redirect([$this->resource, 'module' => 'object']);
            }
        }
    }

    /**
     * Upload the asset and create digital object with derivatives.
     */
    public function processForm()
    {
        $digitalObject = new QubitDigitalObject();

        if (null !== $this->form->getValue('file')) {
            $name = $this->form->getValue('file')->getOriginalName();
            $content = file_get_contents($this->form->getValue('file')->getTempName());
            $digitalObject->assets[] = new QubitAsset($name, $content);
            $digitalObject->usageId = QubitTerm::MASTER_ID;
            
            // Store temp path for metadata extraction
            $this->uploadedFilePath = $this->form->getValue('file')->getTempName();
        } elseif (null !== $this->form->getValue('url')) {
            try {
                $digitalObject->importFromURI($this->form->getValue('url'));
            } catch (sfException $e) {
                $this->logMessage($e->getMessage(), 'err');
            }
        }

        $this->resource->digitalObjectsRelatedByobjectId[] = $digitalObject;
    }

    
    protected function getAhgSetting($key, $default = null)
    {
        $value = DB::table('ahg_settings')
            ->where('setting_key', $key)
            ->value('setting_value');
        return $value !== null ? $value : $default;
    }


    protected function addFields($request)
    {
        // Single upload
        if (0 < count($request->getFiles())) {
            $this->form->setValidator('file', new sfValidatorFile());
        }
        $this->form->setWidget('file', new sfWidgetFormInputFile());

        // URL
        if (isset($request->url) && 'http://' != $request->url) {
            $this->form->setValidator('url', new QubitValidatorUrl());
        }
        $this->form->setDefault('url', 'http://');
        $this->form->setWidget('url', new sfWidgetFormInput());
    }





    
    
    
    
    
    


    

    protected function runMetadataBackground()
    {
        if (!($this->resource instanceof QubitInformationObject)) {
            return;
        }
        
        // catalogue#324: the one switch for extraction on upload (AHG Settings > Metadata > Extract on Upload), on unless switched off.
        if (DB::table('ahg_settings')->where('setting_key', 'meta_extract_on_upload')->value('setting_value') === 'false') {
            return;
        }

        $script = sfConfig::get('sf_plugins_dir') . '/ahgThemeB5Plugin/lib/process_metadata.php';
        $ioId = $this->resource->id;
        
        // Run in background (non-blocking)
        $cmd = "php $script $ioId >> /var/log/atom_metadata.log 2>&1 &";
        exec($cmd);
        
        error_log("METADATA: Queued background processing for IO $ioId");
    }

}
