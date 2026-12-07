<?php

/**
 * Lists published records that carry an active security classification above
 * level 0. Read-only: it changes nothing.
 *
 * The publish gate's security check only started working in v3.121.264 (its
 * table name was wrong before), so records classified and published before then
 * passed the gate. This finds them so staff can declassify or unpublish each one.
 *
 *   php symfony security:published-classified          (or bin/ahg-cli.php)
 *   php symfony security:published-classified --csv=/path/file.csv
 */
class securityPublishedClassifiedTask extends arBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('csv', null, sfCommandOption::PARAMETER_REQUIRED, 'Also write the list to this CSV file'),
        ]);

        $this->namespace = 'security';
        $this->name = 'published-classified';
        $this->briefDescription = 'List published records that carry a security classification above level 0 (read-only)';
        $this->detailedDescription = 'Lists every published description with an active security classification above level 0: id, slug, title, classification and level. Nothing is changed.';
    }

    public function execute($arguments = [], $options = [])
    {
        parent::execute($arguments, $options);

        require_once sfConfig::get('sf_root_dir').'/atom-framework/bootstrap.php';
        $db = \Illuminate\Database\Capsule\Manager::class;

        if (!$db::schema()->hasTable('object_security_classification')) {
            $this->logSection('security', 'No security classification tables on this site: nothing to check.');

            return 0;
        }

        $rows = $db::table('object_security_classification as osc')
            ->join('security_classification as sc', 'sc.id', '=', 'osc.classification_id')
            ->join('status as st', function ($j) {
                $j->on('st.object_id', '=', 'osc.object_id')
                    ->where('st.type_id', '=', \QubitTerm::STATUS_TYPE_PUBLICATION_ID)
                    ->where('st.status_id', '=', \QubitTerm::PUBLICATION_STATUS_PUBLISHED_ID);
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'osc.object_id')
            ->leftJoin('information_object as io', 'io.id', '=', 'osc.object_id')
            ->leftJoin('information_object_i18n as ioi', function ($j) {
                $j->on('ioi.id', '=', 'io.id')->on('ioi.culture', '=', 'io.source_culture');
            })
            ->where('osc.active', 1)
            ->where('sc.level', '>', 0)
            ->orderByDesc('sc.level')
            ->orderBy('osc.object_id')
            ->select(['osc.object_id', 's.slug', 'ioi.title', 'sc.name as classification', 'sc.level'])
            ->get();

        $this->logSection('security', sprintf('%d published record(s) with a classification above level 0.', count($rows)));
        foreach ($rows as $r) {
            $this->log(sprintf('  %d  %s  [%s, level %d]  %s', $r->object_id, $r->slug, $r->classification, $r->level, $r->title));
        }

        if (!empty($options['csv'])) {
            $fh = fopen($options['csv'], 'w');
            if (!$fh) {
                throw new sfException('Cannot write '.$options['csv']);
            }
            fputcsv($fh, ['object_id', 'slug', 'title', 'classification', 'level']);
            foreach ($rows as $r) {
                fputcsv($fh, [$r->object_id, $r->slug, $r->title, $r->classification, $r->level]);
            }
            fclose($fh);
            $this->logSection('security', 'CSV written to '.$options['csv']);
        }

        return 0;
    }
}
