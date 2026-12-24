<?php

/**
 * A fixed repository route that is only generated when the caller names its action.
 *
 * ExplicitRoute already requires the module. That is not enough for these routes: base AtoM's
 * repository save redirects with [$resource, 'module' => 'repository'] and no action, the
 * route's own default action fills the gap, and the record was serialised into the query
 * string of /repository/holdings (a 404 after every institution save, #256). Requiring the
 * action means only calls that really meant holdings or autocomplete get these routes.
 * Incoming request matching is unchanged.
 */
class RepositoryActionRoute extends \ExplicitRoute
{
    public function matchesParameters($params, $context = [])
    {
        if (!is_array($params) || !isset($params['action'])) {
            return false;
        }

        return parent::matchesParameters($params, $context);
    }
}
