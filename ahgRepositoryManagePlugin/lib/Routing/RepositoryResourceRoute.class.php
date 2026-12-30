<?php

/**
 * A /repository/:slug route that only binds to a repository.
 *
 * QubitResourceRoute finds any record by its slug, so /repository/<a description's slug> opened
 * a description in the repository page, which calls repository-only methods and answered 500.
 * Anything that is not a repository now answers 404.
 */
class RepositoryResourceRoute extends \QubitResourceRoute
{
    public function bind($context, $params)
    {
        $bound = parent::bind($context, $params);

        if (!$this->resource instanceof \QubitRepository) {
            throw new \sfError404Exception();
        }

        return $bound;
    }
}
