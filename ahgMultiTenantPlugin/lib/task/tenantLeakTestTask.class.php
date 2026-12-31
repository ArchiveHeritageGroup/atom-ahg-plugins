<?php

use AhgMultiTenant\Services\TenantScope;
use AhgMultiTenant\Services\TenantService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * php symfony tenant:leak-test --setup --password=... | --check | --teardown
 *
 * Cross-tenant leak test (#284). TEST INSTANCES ONLY: --setup and --teardown
 * write to the database. --setup makes two tenants (leak-a, leak-b), each with
 * a repository, a draft description holding a text file, and an editor bound
 * to the tenant, and writes the fixture list (JSON) for
 * testing/tenant-leak-check.js. --check tests in process that each tenant's
 * user is denied the other's record and file and is kept off the shared view
 * cache. --teardown removes everything --setup made.
 */
class tenantLeakTestTask extends arBaseTask
{
    private const TENANTS = ['a', 'b'];
    private int $fail = 0;

    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('setup', null, sfCommandOption::PARAMETER_NONE, 'Create the two test tenants and their fixtures'),
            new sfCommandOption('check', null, sfCommandOption::PARAMETER_NONE, 'Run the in-process leak checks'),
            new sfCommandOption('teardown', null, sfCommandOption::PARAMETER_NONE, 'Remove the fixtures'),
            new sfCommandOption('password', null, sfCommandOption::PARAMETER_REQUIRED, 'Password for the two test users (--setup)'),
            new sfCommandOption('fixtures', null, sfCommandOption::PARAMETER_REQUIRED, 'Fixture list path', sys_get_temp_dir().'/tenant-leak-fixtures.json'),
        ]);
        $this->namespace = 'tenant';
        $this->name = 'leak-test';
        $this->briefDescription = 'Cross-tenant leak test fixtures and checks (test instances only)';
    }

    public function execute($arguments = [], $options = [])
    {
        parent::execute($arguments, $options);
        $bootstrap = sfConfig::get('sf_root_dir').'/atom-framework/bootstrap.php';
        if (file_exists($bootstrap)) {
            require_once $bootstrap;
        }
        if (!empty($options['setup'])) {
            if (strlen((string) $options['password']) < 12) {
                throw new sfException('Give --password of at least 12 characters');
            }
            $this->setup((string) $options['password'], $options['fixtures']);
        }
        if (!empty($options['check'])) {
            $this->check($this->fixtures($options['fixtures']));
            $this->logSection('tenant', $this->fail ? "{$this->fail} check(s) FAILED" : 'all in-process checks passed', null, $this->fail ? 'ERROR' : 'INFO');
        }
        if (!empty($options['teardown'])) {
            $this->teardown($this->fixtures($options['fixtures']), $options['fixtures']);
        }

        return $this->fail ? 1 : 0;
    }

    private function setup(string $password, string $path): void
    {
        if (is_file($path)) {
            throw new sfException("Fixtures already exist ({$path}). Run --teardown first");
        }
        $out = ['created' => date('c'), 'tenants' => []];
        foreach (self::TENANTS as $x) {
            $token = 'leaktoken'.$x.bin2hex(random_bytes(4));

            $repo = new QubitRepository();
            $repo->authorizedFormOfName = 'Leak test repository '.strtoupper($x);
            $repo->save();

            $io = new QubitInformationObject();
            $io->parentId = QubitInformationObject::ROOT_ID;
            $io->repositoryId = $repo->id;
            $io->identifier = 'LEAK-'.strtoupper($x);
            $io->title = 'Leak test record '.strtoupper($x).' '.$token;
            $io->setPublicationStatus(QubitTerm::PUBLICATION_STATUS_DRAFT_ID);
            $do = new QubitDigitalObject();
            $do->usageId = QubitTerm::MASTER_ID;
            $do->assets[] = new QubitAsset('leak-'.$x.'.txt', 'Leak test file '.$token);
            $io->digitalObjectsRelatedByobjectId[] = $do;
            $io->save();

            $user = new QubitUser();
            $user->username = 'leak-user-'.$x;
            $user->email = 'leak-'.$x.'@test.local';
            $user->setPassword($password);
            $user->active = true;
            $user->save();
            $group = new QubitAclUserGroup();
            $group->userId = $user->id;
            $group->groupId = QubitAclGroup::EDITOR_ID;
            $group->save();

            $t = TenantService::create(['name' => 'Leak test tenant '.strtoupper($x), 'code' => 'leak-'.$x, 'status' => 'active', 'repository_id' => $repo->id]);
            if (!$t['success']) {
                throw new sfException('Tenant: '.$t['message']);
            }
            $a = TenantService::assignUser($t['tenant']->id, $user->id, 'editor');
            if (!$a['success']) {
                throw new sfException('Tenant user: '.$a['message']);
            }

            $file = DB::table('digital_object')->where('object_id', $io->id)->first(['path', 'name']);
            $out['tenants'][$x] = ['tenant_id' => (int) $t['tenant']->id, 'repository_id' => (int) $repo->id, 'record_id' => (int) $io->id,
                'user_id' => (int) $user->id, 'email' => $user->email, 'token' => $token,
                'record' => '/index.php/'.$io->slug, 'file' => $file ? $file->path.$file->name : null,
                'file_path' => $file->path ?? null, 'file_name' => $file->name ?? null];
        }
        file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        chmod($path, 0600);
        $this->logSection('tenant', "fixtures written to {$path}");
    }

    private function check(array $f): void
    {
        ahgMultiTenantPluginConfiguration::registerIsolation();
        TenantScope::clearCache();
        $filter = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance();
        foreach (self::TENANTS as $x) {
            $y = 'a' === $x ? 'b' : 'a';
            $me = $f['tenants'][$x];
            $other = $f['tenants'][$y];
            $hidden = TenantScope::hiddenObjectIds($me['user_id']);
            $this->ok(in_array($other['record_id'], $hidden, true), "user {$x}: tenant {$y} record hidden");
            $this->ok(!in_array($me['record_id'], $hidden, true), "user {$x}: own record visible");
            $restricted = $filter->getRestrictedObjectIds($me['user_id']);
            $this->ok(in_array($other['record_id'], $restricted, true), "user {$x}: search filter leaves out tenant {$y} record");
            $this->ok(!in_array($me['record_id'], $restricted, true), "user {$x}: search filter keeps own record");
            if ($other['file_path']) {
                $this->ok(TenantScope::fileHidden($me['user_id'], $other['file_path'], $other['file_name']), "user {$x}: tenant {$y} file refused");
                $this->ok(!TenantScope::fileHidden($me['user_id'], $me['file_path'], $me['file_name']), "user {$x}: own file allowed");
            } else {
                $this->ok(false, "tenant {$y}: fixture has no file");
            }
            $this->ok(null !== TenantScope::allowedRepositoryIds($me['user_id']), "user {$x}: scoped, so the shared view cache is bypassed");
        }
        $count = DB::table('information_object')->where('repository_id', $f['tenants']['a']['repository_id'])->count();
        $this->ok($count > 0, 'fixtures still present');
    }

    private function teardown(array $f, string $path): void
    {
        foreach ($f['tenants'] as $t) {
            if ($io = QubitInformationObject::getById($t['record_id'])) {
                foreach ($io->digitalObjectsRelatedByobjectId as $do) {
                    $do->delete();
                }
                $io->delete();
            }
            if ($r = QubitRepository::getById($t['repository_id'])) {
                $r->delete();
            }
            TenantService::removeUser($t['tenant_id'], $t['user_id']);
            $d = TenantService::delete($t['tenant_id']);
            if (!$d['success']) {
                $this->log('tenant '.$t['tenant_id'].': '.$d['message']);
            }
            if ($u = QubitUser::getById($t['user_id'])) {
                $u->delete();
            }
        }
        @unlink($path);
        $this->logSection('tenant', 'fixtures removed');
    }

    private function fixtures(string $path): array
    {
        $f = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (!is_array($f) || empty($f['tenants']['a']) || empty($f['tenants']['b'])) {
            throw new sfException("No fixtures at {$path}. Run --setup first");
        }

        return $f;
    }

    private function ok(bool $c, string $what): void
    {
        $this->log(($c ? 'PASS ' : 'FAIL ').$what);
        $this->fail += $c ? 0 : 1;
    }
}
