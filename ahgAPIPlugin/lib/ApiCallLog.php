<?php

use Illuminate\Database\Capsule\Manager as DB;

/**
 * One row per catalogue read made with an API key (table ahg_api_call_log): the
 * key, the endpoint, the record asked for, how many results went back, the HTTP
 * status and when. Assistants such as the AHG Archives MCP reach the catalogue
 * only through API keys, so this is the record of what agents asked for and were
 * given. A client may name the tool it is serving in an X-Agent-Tool header.
 *
 * Search words are not stored: only the endpoint and the number of results.
 * Signed-in browser sessions are not logged here. Logging never stops a read: if
 * the table is missing or the insert fails, the read goes ahead.
 */
class ApiCallLog
{
    private static ?bool $ready = null;

    /**
     * @param null|array $keyInfo AhgApiController::$apiKeyInfo
     */
    public static function record(?array $keyInfo, string $endpoint, ?string $target, int $resultCount, int $status = 200): void
    {
        if (($keyInfo['type'] ?? null) !== 'ahg_api_key' || empty($keyInfo['id'])) {
            return;
        }

        try {
            if (null === self::$ready) {
                self::$ready = DB::schema()->hasTable('ahg_api_call_log');
            }
            if (!self::$ready) {
                return;
            }
            $tool = (string) ($_SERVER['HTTP_X_AGENT_TOOL'] ?? '');
            DB::table('ahg_api_call_log')->insert([
                'api_key_id' => (int) $keyInfo['id'],
                'user_id' => isset($keyInfo['user_id']) ? (int) $keyInfo['user_id'] : null,
                'endpoint' => mb_substr($endpoint, 0, 50),
                'agent_tool' => preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $tool) ? $tool : null,
                'target' => null === $target ? null : mb_substr($target, 0, 255),
                'result_count' => max(0, $resultCount),
                'status_code' => $status,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            error_log('api.call_log_failed: '.$e->getMessage());
        }
    }
}
