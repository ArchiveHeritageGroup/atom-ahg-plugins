<?php

use AtomFramework\Services\ResultCitationService as Cites;

/**
 * Cite these results (catalogue#321): cite a GLAM browse view, and show or
 * download a citation. The browse page remembers each view with the total it
 * counted for this viewer; the Cite button posts only that view's key.
 */
class displayCiteActions extends sfActions
{
    public function preExecute()
    {
        if (!class_exists('\\AtomFramework\\Services\\ResultCitationService') || !Cites::tableReady()) {
            $this->forward404();
        }
        if ($this->getRequest()->isMethod('post') && class_exists('\\AtomFramework\\Services\\CsrfService')
            && !\AtomFramework\Services\CsrfService::validateToken((string) $this->getRequest()->getParameter('_ahg_csrf_token'))) {
            $this->getResponse()->setStatusCode(403);
            $this->getResponse()->setContent('Request refused: the form has expired. Reload the page and try again.');
            $this->getResponse()->send();

            throw new sfStopException();
        }
    }

    /** POST /glam/cite - cite a browse view this session has just shown. */
    public function executeCreate(sfWebRequest $request)
    {
        $this->forward404Unless($request->isMethod('post'));
        $key = (string) $request->getParameter('key', '');
        $views = (array) $this->getUser()->getAttribute('cite_views', []);
        if (!isset($views[$key]['params'])) {
            $this->getUser()->setFlash('error', $this->getContext()->getI18N()->__('That view is no longer available to cite. Open the results again and press Cite.'));
            $this->redirect('@glam_browse');
        }
        $userId = $this->getUser()->isAuthenticated() ? (int) $this->getUser()->getAttribute('user_id') : null;
        $cite = Cites::citeBrowse((array) $views[$key]['params'], (int) $views[$key]['total'], $userId ?: null);
        $this->redirect('@glam_cite_show?code='.$cite->code);
    }

    /** GET /glam/cite/:code - the citation; the results re-run under the reader's rights. */
    public function executeShow(sfWebRequest $request)
    {
        $this->cite = $this->findCite($request);
        $base = $this->baseUrl($this->cite->code);
        $culture = $this->getUser()->getCulture();
        $this->facts = Cites::facts($this->cite, $base);
        $this->formats = [];
        foreach (Cites::FORMATS as $f) {
            $this->formats[$f] = Cites::format($this->cite, $f, $base, $culture);
        }
        $params = (array) json_decode((string) $this->cite->params, true);
        ksort($params); // MySQL JSON reorders keys; keep the link stable
        $this->browseUrl = 'browse' === $this->cite->kind ? $this->getController()->genUrl('@glam_browse').($params ? '?'.http_build_query($params) : '') : null;
        $this->records = 'answer' === $this->cite->kind ? Cites::visibleRecords($this->cite, $culture) : [];
        $this->currentVersion = Cites::softwareVersion();
        $this->currentGeneration = Cites::indexGeneration();
        $this->getResponse()->setTitle($this->getContext()->getI18N()->__('Cite these results'));
    }

    /** GET /glam/cite/:code/:format - one format as text, or a .bib / .ris file. */
    public function executeFormat(sfWebRequest $request)
    {
        $cite = $this->findCite($request);
        $format = (string) $request->getParameter('format');
        $this->forward404Unless(in_array($format, Cites::FORMATS, true));
        $base = $this->baseUrl($cite->code);
        $body = Cites::format($cite, $format, $base, $this->getUser()->getCulture());
        $response = $this->getResponse();
        if ('bibtex' === $format) {
            $response->setContentType('application/x-bibtex; charset=utf-8');
            $response->setHttpHeader('Content-Disposition', 'attachment; filename="cite-'.$cite->code.'.bib"');
        } elseif ('ris' === $format) {
            $response->setContentType('application/x-research-info-systems; charset=utf-8');
            $response->setHttpHeader('Content-Disposition', 'attachment; filename="cite-'.$cite->code.'.ris"');
        } else {
            $response->setContentType('text/plain; charset=utf-8');
        }

        return $this->renderText($body);
    }

    /** The site address citations are built on, from the route itself (with or without index.php). */
    private function baseUrl(string $code): string
    {
        return (string) preg_replace('#/glam/cite/[a-z0-9]{8}$#', '', $this->getController()->genUrl('@glam_cite_show?code='.$code, true));
    }

    private function findCite(sfWebRequest $request): object
    {
        $cite = Cites::find((string) $request->getParameter('code'));
        $this->forward404Unless(null !== $cite);

        return $cite;
    }
}
