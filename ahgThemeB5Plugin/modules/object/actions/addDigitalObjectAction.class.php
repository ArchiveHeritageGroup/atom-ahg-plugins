<?php
use AtomExtensions\Services\AclService;
use Illuminate\Database\Capsule\Manager as DB;

/*
 * This file is part of the Access to Memory (AtoM) software.
 * Modified by The AHG to include Universal Metadata Extraction
 */


use AtomFramework\Http\Controllers\AhgController;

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
                $this->processForm();

                // Dual-mode: Propel save (works via PropelBridge in both modes)
                if (class_exists('\\AtomFramework\\Services\\Write\\WriteServiceFactory')) {
                    $this->resource->save(); // PropelBridge still available; Phase 4 will replace
                } else {
                    $this->resource->save();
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

                // External-URI link: the reference is stored instantly (no
                // download), then derivatives (thumbnail/reference) are generated
                // and the record reindexed in the background - so the request never
                // blocks on the remote fetch (which used to hang past php-fpm's
                // request_terminate_timeout and roll the whole save back).
                $this->generateExternalDerivativesBackground();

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
        // DEFERRED: new QubitDigitalObject is part of complex Propel asset pipeline - not wrapped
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
                // "Link to an external digital object": store the URI reference
                // (usageId EXTERNAL_URI_ID, name, path) WITHOUT synchronously
                // downloading the remote bitstream. The download hangs past
                // php-fpm's request_terminate_timeout (90s) for slow/large/
                // unreachable URLs, which killed the request and rolled back the
                // whole save - so the link "reported success" but never persisted.
                $digitalObject->createDerivatives = false;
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

    /**
     * For an external-URI digital object, generate derivatives (download the
     * remote bitstream + build thumbnail/reference) and update the search index
     * in the background. Runs `digitalobject:regen-derivatives`, which natively
     * handles EXTERNAL_URI usage, so the web request is never blocked on the
     * remote fetch.
     */
    protected function generateExternalDerivativesBackground()
    {
        if (!($this->resource instanceof QubitInformationObject)) {
            return;
        }

        $do = $this->resource->getDigitalObject();
        if (!$do || (int) $do->usageId !== (int) QubitTerm::EXTERNAL_URI_ID) {
            return;
        }

        $slug = $this->resource->slug;
        if (empty($slug)) {
            return;
        }

        $root = sfConfig::get('sf_root_dir');
        $log = sfConfig::get('sf_log_dir') . '/external_derivatives.log';
        // --force: skip the interactive confirmation (this runs non-interactively).
        // --only-externals: touch only the external-URI object, not other derivatives.
        $cmd = 'cd ' . escapeshellarg($root)
            . ' && php symfony digitalobject:regen-derivatives'
            . ' --slug=' . escapeshellarg($slug)
            . ' --only-externals --force --index >> ' . escapeshellarg($log) . ' 2>&1 &';
        exec($cmd);

        error_log('EXTERNAL DO: queued background derivative generation for ' . $slug);
    }

}
