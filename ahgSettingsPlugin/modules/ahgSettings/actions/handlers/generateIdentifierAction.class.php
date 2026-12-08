<?php

use AtomExtensions\Services\NumberingService;
use AtomFramework\Http\Controllers\AhgController;

/**
 * Generate Identifier API Action
 *
 * AJAX endpoint for generating/previewing identifiers.
 *
 * GET /ahgSettings/generateIdentifier?sector=museum&preview=1
 * POST /ahgSettings/generateIdentifier (sector=museum) - generates and reserves
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class AhgSettingsGenerateIdentifierAction extends AhgController
{
    public function execute($request)
    {
        // Must be authenticated
        if (!$this->context->user->isAuthenticated()) {
            return $this->renderJson(['error' => 'Unauthorized'], 401);
        }

        $sector = $request->getParameter('sector');
        $repositoryId = $request->getParameter('repository_id');
        $preview = $request->getParameter('preview', false);

        if (!$sector) {
            return $this->renderJson(['error' => 'Sector is required'], 400);
        }

        // Build context from request
        $context = [];
        if ($request->getParameter('repo')) {
            $context['repo'] = $request->getParameter('repo');
        }
        if ($request->getParameter('fonds')) {
            $context['fonds'] = $request->getParameter('fonds');
        }
        if ($request->getParameter('series')) {
            $context['series'] = $request->getParameter('series');
        }
        if ($request->getParameter('dept')) {
            $context['dept'] = $request->getParameter('dept');
        }
        if ($request->getParameter('type')) {
            $context['type'] = $request->getParameter('type');
        }
        if ($request->getParameter('project')) {
            $context['project'] = $request->getParameter('project');
        }

        try {
            $service = NumberingService::getInstance();

            if ($preview || $request->isMethod('get')) {
                // Preview only - don't consume sequence
                $info = $service->getNumberingInfo($sector, $context, $repositoryId ? (int) $repositoryId : null);

                return $this->renderJson([
                    'success' => true,
                    'preview' => true,
                    'identifier' => $info['next_reference'],
                    'scheme' => $info['scheme_name'],
                    'pattern' => $info['pattern'],
                    'auto_generate' => $info['auto_generate'],
                    'allow_override' => $info['allow_override'],
                ]);
            }

            // Generate and reserve
            $identifier = $service->getNextReference($sector, $context, $repositoryId ? (int) $repositoryId : null);

            return $this->renderJson([
                'success' => true,
                'preview' => false,
                'identifier' => $identifier,
            ]);
        } catch (\Exception $e) {
            // Log the database detail; never show SQL or SQLSTATE text in the form.
            error_log('ahgSettings generate identifier: '.$e->getMessage());

            return $this->renderJson([
                'error' => self::friendlyError($e),
            ], 500);
        }
    }

    /**
     * Plain message for the form. A missing numbering_scheme table (SQLSTATE 42S02)
     * means numbering was never installed on this site.
     */
    private static function friendlyError(\Exception $e): string
    {
        $msg = $e->getMessage();
        if (false !== stripos($msg, '42S02') || false !== stripos($msg, 'numbering_scheme')) {
            return 'Identifier numbering is not set up';
        }

        return 'Could not generate the identifier - see the server log';
    }
}
