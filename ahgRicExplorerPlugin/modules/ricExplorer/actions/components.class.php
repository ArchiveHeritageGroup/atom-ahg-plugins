<?php
class ricExplorerComponents extends AhgComponents
{
    public function executeRicPanel()
    {
        // The data behind the panel is for signed-in users (config/security.yml), so a visitor
        // gets no panel. They used to get one that could only show an error.
        $this->resourceId = isset($this->resource) && $this->getUser()->isAuthenticated() ? $this->resource->id : null;
        return sfView::SUCCESS;
    }
}
