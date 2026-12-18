<?php
/**
 * CLI Task: move terms from one vocabulary (taxonomy) to another (#257).
 *
 * Usage: php symfony display:move-terms --from=Genre --to=Period --terms="IA" [--apply]
 */

class displayMoveTermsTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('from', null, sfCommandOption::PARAMETER_REQUIRED, 'Vocabulary the terms are in now (name or id)'),
            new sfCommandOption('to', null, sfCommandOption::PARAMETER_REQUIRED, 'Vocabulary to move them to (name or id); created if no vocabulary has that name'),
            new sfCommandOption('terms', null, sfCommandOption::PARAMETER_REQUIRED, 'Term names, separated by |'),
            new sfCommandOption('apply', null, sfCommandOption::PARAMETER_NONE, 'Make the change (without it, only report)'),
        ]);

        $this->namespace = 'display';
        $this->name = 'move-terms';
        $this->briefDescription = 'Move terms from one vocabulary to another, for example out of Genre into Period';
        $this->detailedDescription = <<<EOF
AtoM has no screen for moving a term to another vocabulary. This task does it,
keeping every link between the terms and the descriptions that use them, so a
vocabulary can get its own browse filter (GLAM browse > Settings > Vocabulary filters).

Report first, then apply:

  [php symfony display:move-terms --from=Genre --to=Period --terms="IA"|INFO]
  [php symfony display:move-terms --from=Genre --to="Site type" --terms="Stone walling|Cave site|Open air" --apply|INFO]

Narrower terms move with their broader term. Then run
[php symfony search:populate|INFO] so the search index lists the terms under their new vocabulary.
EOF;
    }

    public function execute($arguments = [], $options = [])
    {
        sfContext::createInstance($this->configuration);

        $from = $this->taxonomy((string) $options['from']);
        if (!$from) {
            throw new sfException('No vocabulary called '.$options['from']);
        }
        $to = $this->taxonomy((string) $options['to']);
        $names = array_values(array_filter(array_map('trim', explode('|', (string) $options['terms']))));
        if (!$names) {
            throw new sfException('Give the term names with --terms="A|B"');
        }

        $moves = [];
        foreach ($names as $name) {
            $found = Illuminate\Database\Capsule\Manager::table('term as t')
                ->join('term_i18n as ti', 'ti.id', '=', 't.id')
                ->where('t.taxonomy_id', $from->id)
                ->whereRaw('LOWER(TRIM(ti.name)) = ?', [mb_strtolower($name)])
                ->distinct()->pluck('t.id')->all();
            if (1 !== count($found)) {
                $this->logSection('move-terms', sprintf('"%s": %d terms with that name in %s, skipped', $name, count($found), $from->getName(['cultureFallback' => true])), null, 'ERROR');

                continue;
            }
            foreach ($this->withNarrower(QubitTerm::getById((int) $found[0])) as $term) {
                $moves[$term->id] = $term;
            }
        }

        $uses = 0;
        foreach ($moves as $term) {
            $n = (int) Illuminate\Database\Capsule\Manager::table('object_term_relation')->where('term_id', $term->id)->count();
            $uses += $n;
            $this->logSection('move-terms', sprintf('%s (%d descriptions)', $term->getName(['cultureFallback' => true]), $n));
        }
        $toName = $to ? $to->getName(['cultureFallback' => true]) : $options['to'].' (new vocabulary)';
        $this->logSection('move-terms', sprintf('%d terms, %d uses: %s -> %s', count($moves), $uses, $from->getName(['cultureFallback' => true]), $toName));

        if (!$options['apply']) {
            $this->logSection('move-terms', 'Nothing changed. Add --apply to move them.');

            return 0;
        }
        if (!$moves) {
            return 1;
        }

        // Saving a term updates its search document, which fails from the command
        // line (no search configuration loaded) after the row is written and would
        // stop the run half way. The index is rebuilt afterwards instead.
        QubitSearch::disable();

        if (!$to) {
            $to = new QubitTaxonomy();
            $to->parentId = QubitTaxonomy::ROOT_ID;
            $to->setName((string) $options['to'], ['culture' => sfConfig::get('sf_default_culture', 'en')]);
            $to->save();
            $this->logSection('move-terms', 'Created vocabulary '.$options['to'].' (id '.$to->id.')');
        }

        foreach ($moves as $term) {
            $term->taxonomyId = $to->id;
            $term->save();
        }
        $this->logSection('move-terms', sprintf('Moved %d terms to %s (id %d). Now run: php symfony search:populate', count($moves), $to->getName(['cultureFallback' => true]), $to->id));

        return 0;
    }

    /** A vocabulary by id or by name in any language; null when there is none. */
    private function taxonomy(string $key): ?QubitTaxonomy
    {
        if (ctype_digit($key)) {
            return QubitTaxonomy::getById((int) $key);
        }
        $ids = Illuminate\Database\Capsule\Manager::table('taxonomy_i18n')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($key))])->pluck('id')->unique()->all();
        if (count($ids) > 1) {
            throw new sfException('More than one vocabulary is called '.$key.': use its id');
        }

        return $ids ? QubitTaxonomy::getById((int) $ids[0]) : null;
    }

    /** @return QubitTerm[] the term and every narrower term under it */
    private function withNarrower(QubitTerm $term): array
    {
        $out = [$term];
        foreach (Illuminate\Database\Capsule\Manager::table('term')->where('parent_id', $term->id)->pluck('id') as $childId) {
            $out = array_merge($out, $this->withNarrower(QubitTerm::getById((int) $childId)));
        }

        return $out;
    }
}
