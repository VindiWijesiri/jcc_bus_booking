<?php
/**
 * JCC.LK - KainGlobe / ktrack.lk Server-Side GPS Integration Controller
 *
 * Authenticates server-side ONLY (credentials never exposed to browser/customers),
 * polls real live telemetry from KainGlobe VTS (basic.ktrack.lk), caches results
 * in MySQL (`gps_positions`), and safely matches vehicles by IMEI or reg. number.
 */

declare(strict_types=1);

class KtrackController
{
    public static function config(): array
    {
        return [
            'enabled'       => get_setting('ktrack_enabled', '0') === '1',
            'base_url'      => rtrim(trim(get_setting('ktrack_base_url', 'https://basic.ktrack.lk')), '/'),
            'username'      => trim(get_setting('ktrack_username', '')),
            'password'      => get_setting('ktrack_password', ''),
            'cache_seconds' => max(10, min(300, (int)get_setting('ktrack_cache_seconds', '10'))),
            'last_sync'     => get_setting('ktrack_last_sync', ''),
            'last_error'    => get_setting('ktrack_last_error', ''),
        ];
    }

    public static function isConfigured(): bool
    {
        $c = self::config();
        return $c['enabled'] && $c['base_url'] !== '' && $c['username'] !== '' && $c['password'] !== '';
    }

    private static function cookieFile(): string
    {
        $dir = ROOT_PATH . '/storage/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return is_dir($dir) && is_writable($dir)
            ? $dir . '/ktrack_session.cookie'
            : sys_get_temp_dir() . '/jcc_ktrack_session.cookie';
    }

    private static function saveSetting(string $key, string $val): void
    {
        db()->prepare(
            "INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'gps')
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        )->execute([$key, $val]);
    }

    private static function normalizeReg(string $reg): string
    {
        return strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', $reg));
    }

    /**
     * Converts KainGlobe JS object literal `{root :[[{c_nm : 'val',...}]]}` into a PHP array safely (no eval).
     */
    private static function parseKainGlobePayload(string $raw): ?array
    {
        $trim = trim($raw);
        if ($trim === '' || stripos($trim, 'ERROR_IN_GETTING_DATA') !== false || str_contains($trim, 'APIResponse@')) {
            return null;
        }
        // Try strict JSON first
        $decoded = json_decode($trim, true);
        if (is_array($decoded)) {
            return $decoded['root'] ?? $decoded;
        }

        // Convert JS object notation to valid JSON safely
        $json = $trim;
        // Replace single-quoted string values safely (preserving escaped quotes)
        $json = preg_replace_callback("/'((?:\\\\.|[^'\\\\])*)'/", static function (array $m): string {
            $inner = str_replace(["\\'", '\\\\'], ["'", '\\'], $m[1]);
            return json_encode($inner, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $json);
        // Quote unquoted keys right after { or ,
        $json = preg_replace('/([{,]\s*)([A-Za-z_][A-Za-z0-9_]*)\s*:/', '$1"$2":', (string)$json);

        $decoded = json_decode((string)$json, true);
        if (is_array($decoded) && isset($decoded['root']) && is_array($decoded['root'])) {
            return $decoded['root'];
        }
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Parses KainGlobe datetime (`dd-MM-yyyy HH:mm:ss`) into MySQL `Y-m-d H:i:s`.
     */
    private static function parseKtrackTime(string $raw): string
    {
        $raw = trim($raw);
        $dt = DateTime::createFromFormat('d-m-Y H:i:s', $raw);
        if ($dt instanceof DateTime) {
            return $dt->format('Y-m-d H:i:s');
        }
        $ts = strtotime($raw);
        return $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
    }

    private static function login(array $cfg): array
    {
        if (!function_exists('curl_init') || !function_exists('openssl_public_encrypt')) {
            return ['ok' => false, 'error' => 'PHP cURL or OpenSSL extension is missing.'];
        }

        $cookieFile = self::cookieFile();
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }

        $loginPageUrl = $cfg['base_url'] . '/jsp/kainGlobe_login.jsp';
        $ch = curl_init($loginPageUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEJAR      => $cookieFile,
            CURLOPT_COOKIEFILE     => $cookieFile,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; JCC-ERP-GPS/1.0)',
        ]);
        $html = (string)curl_exec($ch);
        $err = curl_error($ch);
        if ($err !== '' || $html === '') {
            curl_close($ch);
            return ['ok' => false, 'error' => 'Unable to reach tracking server: ' . ($err ?: 'empty response')];
        }

        if (!preg_match('/publicKey\s*=\s*"([^"]+)"/', $html, $km) || empty($km[1])) {
            curl_close($ch);
            return ['ok' => false, 'error' => 'Could not locate encryption key on tracking login page.'];
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($km[1], 64, "\n") . "-----END PUBLIC KEY-----\n";
        $encrypted = '';
        if (!openssl_public_encrypt($cfg['password'], $encrypted, $pem, OPENSSL_PKCS1_PADDING)) {
            curl_close($ch);
            return ['ok' => false, 'error' => 'Failed to encrypt tracking password.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_URL            => $cfg['base_url'] . '/jsp/UserLogin.jsp',
            CURLOPT_POST           => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_REFERER        => $loginPageUrl,
            CURLOPT_POSTFIELDS     => http_build_query([
                'username'      => $cfg['username'],
                'password'      => base64_encode($encrypted),
                'projectName'   => 'VTS',
                'projectentity' => 'EMC',
                'webclient'     => 'false',
                'submit_form'   => 'Login',
            ]),
        ]);
        $resp = (string)curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headers = substr($resp, 0, $hSize);

        // Successful KainGlobe login redirects (302) to index.html
        if ($httpCode !== 302 || stripos($headers, 'index.html') === false) {
            curl_close($ch);
            return ['ok' => false, 'error' => 'KainGlobe login failed. Verify username/password in Admin GPS settings.'];
        }

        // Prime session attributes on goindex.jsp & LiteDashboard.jsp
        curl_setopt_array($ch, [
            CURLOPT_URL            => $cfg['base_url'] . '/jsp/goindex.jsp',
            CURLOPT_POST           => false,
            CURLOPT_HEADER         => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_REFERER        => $cfg['base_url'] . '/jsp/index.html',
        ]);
        curl_exec($ch);

        curl_setopt_array($ch, [
            CURLOPT_URL     => $cfg['base_url'] . '/jsp/LiteDashboard.jsp',
            CURLOPT_REFERER => $cfg['base_url'] . '/jsp/goindex.jsp',
        ]);
        curl_exec($ch);
        curl_close($ch);

        return ['ok' => true];
    }

    private static function fetchRawVehicles(array $cfg): array
    {
        $cookieFile = self::cookieFile();
        $ch = curl_init($cfg['base_url'] . '/GenerateJSON?method=getLiveTrackingAjaxJSON');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_COOKIEFILE     => $cookieFile,
            CURLOPT_COOKIEJAR      => $cookieFile,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_POSTFIELDS     => 'javaclassmethodname=getLiveTrackingAjaxJSON&javaclassname=com.uffizio.tools.projectmanager.GenerateJSONAjax&sSelectedVehicle=&sSelectedImeiNo=&sDurationColumn=0&sourceJsp=LiteDashboard&sStatus=Total&bGeny=false',
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'Origin: ' . $cfg['base_url'],
                'Referer: ' . $cfg['base_url'] . '/jsp/LiteDashboard.jsp',
                'X-Requested-With: XMLHttpRequest',
            ],
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; JCC-ERP-GPS/1.0)',
        ]);
        $out = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return ['code' => $code, 'body' => $out, 'error' => $err];
    }

    /**
     * Syncs live vehicle telemetry into `gps_positions` when stale or forced.
     */
    public static function sync(bool $force = false): array
    {
        $cfg = self::config();
        if (!self::isConfigured()) {
            return ['ok' => false, 'skipped' => true, 'error' => 'KainGlobe GPS integration is disabled or missing credentials.'];
        }

        if (!$force && $cfg['last_sync'] !== '') {
            $elapsed = time() - (int)strtotime($cfg['last_sync']);
            if ($elapsed >= 0 && $elapsed < $cfg['cache_seconds']) {
                return ['ok' => true, 'cached' => true, 'last_sync' => $cfg['last_sync'], 'updated' => 0];
            }
        }

        $cookieFile = self::cookieFile();
        if (!is_file($cookieFile)) {
            $login = self::login($cfg);
            if (!$login['ok']) {
                self::saveSetting('ktrack_last_error', $login['error']);
                return $login;
            }
        }

        $res = self::fetchRawVehicles($cfg);
        $parsed = self::parseKainGlobePayload($res['body']);

        // Retry once with fresh login if session expired (401 or invalid response)
        if ($res['code'] === 401 || $parsed === null) {
            $login = self::login($cfg);
            if (!$login['ok']) {
                self::saveSetting('ktrack_last_error', $login['error']);
                return $login;
            }
            $res = self::fetchRawVehicles($cfg);
            $parsed = self::parseKainGlobePayload($res['body']);
        }

        if ($parsed === null || empty($parsed[0]) || !is_array($parsed[0])) {
            $msg = 'No valid vehicle telemetry received from tracking server.';
            self::saveSetting('ktrack_last_error', $msg);
            return ['ok' => false, 'error' => $msg];
        }

        $buses = db()->query('SELECT id, bus_code, registration_no, gps_device_id FROM buses')->fetchAll();
        $updated = 0;
        $matched = [];

        foreach ($parsed[0] as $v) {
            if (!is_array($v)) {
                continue;
            }
            $lat = $v['lat'] ?? null;
            $lng = $v['lon'] ?? $v['lng'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng)) {
                continue;
            }
            $lat = (float)$lat;
            $lng = (float)$lng;
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
                continue;
            }

            $imei = trim((string)($v['imei'] ?? ''));
            $vNoNorm = self::normalizeReg((string)($v['v_no'] ?? ''));

            $busId = 0;
            foreach ($buses as $b) {
                if ($imei !== '' && trim((string)($b['gps_device_id'] ?? '')) === $imei) {
                    $busId = (int)$b['id'];
                    break;
                }
                if ($vNoNorm !== '' && str_contains(self::normalizeReg((string)$b['registration_no']), $vNoNorm)) {
                    $busId = (int)$b['id'];
                    break;
                }
            }
            if ($busId <= 0) {
                continue;
            }

            // Auto-link IMEI if bus didn't store it yet
            if ($imei !== '') {
                db()->prepare("UPDATE buses SET gps_device_id = ? WHERE id = ? AND (gps_device_id IS NULL OR gps_device_id = '')")
                    ->execute([$imei, $busId]);
            }

            $recordedAt = self::parseKtrackTime((string)($v['time'] ?? $v['inserted_time'] ?? ''));
            $speed = is_numeric($v['spd'] ?? null) ? (float)$v['spd'] : 0.0;
            $heading = is_numeric($v['ang'] ?? null) ? (float)$v['ang'] : null;
            $locText = mb_substr(trim((string)($v['loc'] ?? '')), 0, 250);
            $sats = is_numeric($v['setellite'] ?? null) ? (int)$v['setellite'] : (is_numeric($v['satellite'] ?? null) ? (int)$v['satellite'] : null);
            $devStatus = mb_substr(trim((string)($v['sts'] ?? 'Unknown')), 0, 40);
            $journeyStatus = $speed > 2 ? 'moving' : (strtolower($devStatus) === 'idle' ? 'idle' : 'parked');

            // Deduplicate identical timestamp entries for the same bus
            $dupStmt = db()->prepare('SELECT id, location_text FROM gps_positions WHERE bus_id = ? AND recorded_at = ? LIMIT 1');
            $dupStmt->execute([$busId, $recordedAt]);
            $existing = $dupStmt->fetch();

            if ($existing) {
                if (($existing['location_text'] ?? '') === '' && $locText !== '') {
                    db()->prepare('UPDATE gps_positions SET location_text = ?, satellites = ?, device_status = ? WHERE id = ?')
                        ->execute([$locText, $sats, $devStatus, (int)$existing['id']]);
                }
            } else {
                db()->prepare(
                    'INSERT INTO gps_positions (bus_id, device_id, latitude, longitude, speed_kmh, heading, journey_status, location_text, satellites, device_status, source, recorded_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $busId, $imei ?: null, $lat, $lng, $speed, $heading, $journeyStatus,
                    $locText ?: null, $sats, $devStatus, 'ktrack', $recordedAt,
                ]);
                $updated++;
            }

            $matched[] = [
                'bus_id'        => $busId,
                'v_no'          => (string)($v['v_no'] ?? ''),
                'latitude'      => $lat,
                'longitude'     => $lng,
                'speed_kmh'     => $speed,
                'device_status' => $devStatus,
                'recorded_at'   => $recordedAt,
            ];
        }

        $now = date('Y-m-d H:i:s');
        self::saveSetting('ktrack_last_sync', $now);
        self::saveSetting('ktrack_last_error', '');

        return ['ok' => true, 'cached' => false, 'last_sync' => $now, 'updated' => $updated, 'vehicles' => $matched];
    }

    /**
     * Fetches latest real telemetry rows joined with `buses`.
     */
    public static function latestPositions(bool $includePrivate = false): array
    {
        $sql = 'SELECT b.id, b.bus_code, b.service_name, b.registration_no, b.vehicle_type,
                       b.main_route_label, b.photo_path, b.status AS bus_status, b.is_ac, b.seat_capacity,'
             . ($includePrivate ? ' b.gps_device_id,' : '')
             . '       g.latitude, g.longitude, g.speed_kmh, g.heading, g.journey_status,
                       g.location_text, g.satellites, g.device_status, g.source, g.recorded_at
                FROM buses b
                LEFT JOIN gps_positions g ON g.id = (
                    SELECT g2.id FROM gps_positions g2 WHERE g2.bus_id = b.id ORDER BY g2.recorded_at DESC, g2.id DESC LIMIT 1
                )
                ORDER BY b.id ASC';
        return db()->query($sql)->fetchAll();
    }
}
