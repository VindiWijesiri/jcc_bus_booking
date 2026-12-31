<?php
/**
 * JCC.LK - Fleet GPS Reports & Running Hours Service
 *
 * Fetches REAL historical telemetry from:
 *  1. LankaGPS Solutions (Traccar REST API) for matched devices (e.g. NC-7431)
 *     - /api/reports/trips, /stops, /summary, /events, /route
 *  2. Local MySQL `gps_positions` (populated by KainGlobe ND-3774, LankaGPS & webhooks)
 *     for fallback / non-Traccar buses, using Haversine distance & motion segmentation.
 *
 * Zero fabricated telemetry. Credentials stay strictly server-side.
 * Caches API responses on disk (short TTL for today, long TTL for past completed dates).
 */

declare(strict_types=1);

class GpsReportService
{
    private const TZ = 'Asia/Colombo';

    private static function tz(): DateTimeZone
    {
        return new DateTimeZone(self::TZ);
    }

    private static function cacheDir(): string
    {
        $dir = ROOT_PATH . '/storage/cache/gps_reports';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return is_dir($dir) && is_writable($dir) ? $dir : sys_get_temp_dir();
    }

    private static function cacheRead(string $key, int $ttl): ?array
    {
        $file = self::cacheDir() . '/jcc_gpsr_' . md5($key) . '.json';
        if (!is_file($file)) {
            return null;
        }
        if ((time() - (int)@filemtime($file)) > $ttl) {
            return null;
        }
        $raw = @file_get_contents($file);
        $dec = $raw ? json_decode($raw, true) : null;
        return is_array($dec) ? $dec : null;
    }

    private static function cacheWrite(string $key, array $data): void
    {
        $file = self::cacheDir() . '/jcc_gpsr_' . md5($key) . '.json';
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        if ($h > 0) {
            return "{$h}h {$m}m";
        }
        if ($m > 0) {
            return "{$m}m {$s}s";
        }
        return "{$s}s";
    }

    public static function resolveRange(string $period, ?string $customFrom = null, ?string $customTo = null): array
    {
        $tz = self::tz();
        $now = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');

        switch ($period) {
            case 'today':
                $start = $today;
                $end = $today;
                $label = 'Today (' . $now->format('d M Y') . ')';
                break;
            case 'yesterday':
                $y = $now->modify('-1 day');
                $start = $y->format('Y-m-d');
                $end = $start;
                $label = 'Yesterday (' . $y->format('d M Y') . ')';
                break;
            case 'week':
            case 'this_week':
                $mon = $now->modify('monday this week');
                $start = $mon->format('Y-m-d');
                $end = $today;
                $label = 'This Week (' . $mon->format('d M') . ' – ' . $now->format('d M Y') . ')';
                $period = 'week';
                break;
            case 'prev_week':
            case 'last_week':
                $mon = $now->modify('monday last week');
                $sun = $mon->modify('+6 days');
                $start = $mon->format('Y-m-d');
                $end = $sun->format('Y-m-d');
                $label = 'Previous Week (' . $mon->format('d M') . ' – ' . $sun->format('d M Y') . ')';
                $period = 'prev_week';
                break;
            case 'month':
            case 'this_month':
                $first = $now->modify('first day of this month');
                $start = $first->format('Y-m-d');
                $end = $today;
                $label = 'This Month (' . $now->format('M Y') . ')';
                $period = 'month';
                break;
            case 'custom':
                $start = ($customFrom && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customFrom)) ? $customFrom : $today;
                $end = ($customTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customTo)) ? $customTo : $start;
                if ($end < $start) {
                    [$start, $end] = [$end, $start];
                }
                // Guard max 62-day range for API stability
                $d1 = new DateTimeImmutable($start, $tz);
                $d2 = new DateTimeImmutable($end, $tz);
                if ($d1->diff($d2)->days > 62) {
                    $d1 = $d2->modify('-62 days');
                    $start = $d1->format('Y-m-d');
                }
                $label = $d1->format('d M Y') . ' – ' . $d2->format('d M Y');
                break;
            default:
                $y = $now->modify('-1 day');
                $period = 'yesterday';
                $start = $y->format('Y-m-d');
                $end = $start;
                $label = 'Yesterday (' . $y->format('d M Y') . ')';
                break;
        }

        $startLocal = new DateTimeImmutable($start . ' 00:00:00', $tz);
        $endLocal = new DateTimeImmutable($end . ' 23:59:59', $tz);
        $utc = new DateTimeZone('UTC');

        $includesToday = ($end >= $today);
        $ttl = $includesToday ? 120 : 3600;

        return [
            'period'        => $period,
            'start_date'    => $start,
            'end_date'      => $end,
            'start_local'   => $startLocal->format('Y-m-d H:i:s'),
            'end_local'     => $endLocal->format('Y-m-d H:i:s'),
            'from_utc'      => $startLocal->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            'to_utc'        => $endLocal->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            'label'         => $label,
            'includes_today'=> $includesToday,
            'ttl'           => $ttl,
        ];
    }

    private static function normalizeReg(string $reg): string
    {
        return strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', $reg));
    }

    private static function shortReg(string $reg): string
    {
        $clean = trim((string)preg_replace('/^EP\s*[–-]\s*/iu', '', $reg));
        return trim((string)preg_replace('/\s+/', '-', $clean));
    }

    private static function traccarGet(string $path, int $timeout = 12): array
    {
        $cfg = LankaGpsController::config();
        if (!LankaGpsController::isConfigured()) {
            return ['ok' => false, 'code' => 0, 'error' => 'LankaGPS Traccar integration is not enabled.'];
        }
        $ch = curl_init($cfg['base_url'] . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $cfg['username'] . ':' . $cfg['password'],
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_USERAGENT      => 'JCC-ERP-GPS-Reports/1.0',
        ]);
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['ok' => false, 'code' => $code, 'error' => 'LankaGPS timeout/error: ' . $err];
        }
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'code' => $code, 'error' => 'LankaGPS HTTP ' . $code];
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return ['ok' => false, 'code' => $code, 'error' => 'Invalid JSON from LankaGPS'];
        }
        return ['ok' => true, 'code' => $code, 'data' => $data];
    }

    private static function toColombo(string $isoUtc): string
    {
        try {
            $dt = new DateTimeImmutable($isoUtc);
            return $dt->setTimezone(self::tz())->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return $isoUtc;
        }
    }

    private static function fmtDisplayDt(string $mysqlDt): string
    {
        $ts = strtotime($mysqlDt);
        return $ts ? date('m/d/Y, h:i A', $ts) : $mysqlDt;
    }

    private static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
           + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
        return $r * 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
    }

    /**
     * Lists all buses mapped to their real GPS source (Traccar deviceId or Local DB).
     */
    public static function getDevices(bool $force = false): array
    {
        $cacheKey = 'traccar_devices_map';
        $traccarDevs = $force ? null : self::cacheRead($cacheKey, 600);
        if ($traccarDevs === null) {
            $traccarDevs = [];
            if (LankaGpsController::isConfigured()) {
                $res = self::traccarGet('/api/devices', 8);
                if ($res['ok']) {
                    $traccarDevs = $res['data'];
                    self::cacheWrite($cacheKey, $traccarDevs);
                }
            }
        }

        $buses = db()->query('SELECT id, bus_code, service_name, registration_no, gps_device_id, status FROM buses ORDER BY id ASC')->fetchAll();
        $ptCounts = [];
        try {
            $st = db()->query('SELECT bus_id, COUNT(*) AS cnt, MAX(recorded_at) AS last_at, MAX(source) AS src FROM gps_positions GROUP BY bus_id');
            foreach ($st->fetchAll() as $r) {
                $ptCounts[(int)$r['bus_id']] = $r;
            }
        } catch (Throwable $e) {}

        $out = [];
        foreach ($buses as $b) {
            $busId = (int)$b['id'];
            $imei = trim((string)($b['gps_device_id'] ?? ''));
            $regNorm = self::normalizeReg((string)$b['registration_no']);
            $traccarId = null;
            $devStatus = 'offline';
            $provider = 'none';

            foreach ($traccarDevs as $td) {
                if (!is_array($td)) continue;
                $tdImei = trim((string)($td['uniqueId'] ?? ''));
                $tdName = self::normalizeReg((string)($td['name'] ?? ''));
                if (($imei !== '' && $tdImei === $imei) || ($tdName !== '' && str_contains($regNorm, $tdName))) {
                    $traccarId = (int)$td['id'];
                    $devStatus = strtolower(trim((string)($td['status'] ?? 'offline')));
                    $provider = 'lankagps';
                    break;
                }
            }

            $pc = $ptCounts[$busId] ?? null;
            if ($provider === 'none' && $pc && (int)$pc['cnt'] > 0) {
                $provider = ($pc['src'] === 'ktrack') ? 'ktrack' : 'local';
                $lastTs = $pc['last_at'] ? strtotime((string)$pc['last_at']) : 0;
                $devStatus = ($lastTs > 0 && (time() - $lastTs) <= 900) ? 'online' : 'offline';
            }

            $b = normalize_bus_labels($b);
            $out[] = [
                'id'               => $busId,
                'bus_code'         => $b['bus_code'],
                'service_name'     => $b['service_name'],
                'registration_no'  => $b['registration_no'],
                'short_reg'        => self::shortReg((string)$b['registration_no']),
                'bus_status'       => $b['status'],
                'provider'         => $provider,
                'provider_label'   => $provider === 'lankagps' ? 'LankaGPS (Traccar)' : ($provider === 'ktrack' ? 'KainGlobe (Local DB)' : ($provider === 'local' ? 'GPS History' : 'No GPS Device')),
                'traccar_id'       => $traccarId,
                'device_status'    => $devStatus,
                'local_points'     => (int)($pc['cnt'] ?? 0),
                'last_recorded_at' => $pc['last_at'] ?? null,
            ];
        }
        return $out;
    }

    /**
     * Fetches raw Traccar report endpoint with smart caching.
     */
    private static function fetchTraccarReport(string $ep, int $traccarId, array $range, bool $force = false, int $timeout = 12): array
    {
        $ck = "trc_{$ep}_{$traccarId}_{$range['start_date']}_{$range['end_date']}";
        if (!$force) {
            $cached = self::cacheRead($ck, $range['ttl']);
            if ($cached !== null) {
                return ['ok' => true, 'cached' => true, 'data' => $cached];
            }
        }
        $q = sprintf(
            '/api/reports/%s?deviceId=%d&from=%s&to=%s',
            $ep,
            $traccarId,
            urlencode($range['from_utc']),
            urlencode($range['to_utc'])
        );
        $res = self::traccarGet($q, $timeout);
        if (!$res['ok']) {
            // Fall back to stale cache if server unreachable
            $stale = self::cacheRead($ck, 86400 * 7);
            if ($stale !== null) {
                return ['ok' => true, 'cached' => true, 'stale' => true, 'data' => $stale];
            }
            return $res;
        }
        self::cacheWrite($ck, $res['data']);
        return ['ok' => true, 'cached' => false, 'data' => $res['data']];
    }

    /**
     * Computes trips, stops, summary, and route from local MySQL `gps_positions` for KainGlobe/fallback buses.
     */
    private static function computeFromLocalDb(array $dev, array $range): array
    {
        $st = db()->prepare(
            'SELECT id, latitude, longitude, speed_kmh, heading, journey_status, location_text, satellites, device_status, source, recorded_at
             FROM gps_positions
             WHERE bus_id = ? AND recorded_at BETWEEN ? AND ?
             ORDER BY recorded_at ASC, id ASC
             LIMIT 10000'
        );
        $st->execute([$dev['id'], $range['start_local'], $range['end_local']]);
        $pts = $st->fetchAll();

        $trips = [];
        $stops = [];
        $route = [];
        $totalKm = 0.0;
        $maxSpeed = 0.0;
        $movingSec = 0;
        $stopSec = 0;
        $speedSum = 0.0;
        $speedCnt = 0;

        $inTrip = false;
        $curTrip = null;
        $inStop = false;
        $curStop = null;
        $prev = null;

        foreach ($pts as $p) {
            $lat = (float)$p['latitude'];
            $lng = (float)$p['longitude'];
            $spd = (float)($p['speed_kmh'] ?? 0);
            $ts = strtotime((string)$p['recorded_at']);
            $dt = (string)$p['recorded_at'];
            $loc = trim((string)($p['location_text'] ?? ''));
            $isMoving = ($spd >= 2.0) || (($p['journey_status'] ?? '') === 'moving');

            if ($spd > $maxSpeed) $maxSpeed = $spd;
            $route[] = [
                'time'      => $dt,
                'time_fmt'  => self::fmtDisplayDt($dt),
                'lat'       => $lat,
                'lng'       => $lng,
                'speed_kmh' => round($spd, 2),
                'heading'   => $p['heading'] !== null ? round((float)$p['heading'], 1) : null,
                'ignition'  => $isMoving,
                'motion'    => $isMoving,
                'satellites'=> $p['satellites'] !== null ? (int)$p['satellites'] : null,
                'address'   => $loc !== '' ? $loc : sprintf('%.5f, %.5f', $lat, $lng),
                'source'    => $p['source'] ?? 'local',
                'status'    => $p['device_status'] ?? $p['journey_status'],
            ];

            $segKm = 0.0;
            $segSec = 0;
            if ($prev !== null) {
                $segSec = max(0, $ts - (int)$prev['ts']);
                // Ignore huge offline gaps (> 30 min) for duration accuracy
                $segDist = self::haversineKm((float)$prev['lat'], (float)$prev['lng'], $lat, $lng);
                if ($segDist <= 25.0) { // Reject GPS spike jumps
                    $segKm = $segDist;
                }
                if ($segSec <= 1800) {
                    if ($isMoving) {
                        $movingSec += $segSec;
                    } else {
                        $stopSec += $segSec;
                    }
                }
            }
            $totalKm += $segKm;

            if ($isMoving) {
                $speedSum += $spd;
                $speedCnt++;
                if ($inStop && $curStop !== null) {
                    $dur = max(0, $ts - $curStop['start_ts']);
                    if ($dur >= 120) { // Stops >= 2 min
                        $stops[] = self::finalizeLocalStop($dev, $curStop, $dt, $dur);
                    }
                    $inStop = false;
                    $curStop = null;
                }
                if (!$inTrip) {
                    $inTrip = true;
                    $curTrip = [
                        'start_ts' => $ts, 'start_time' => $dt, 'start_addr' => $loc ?: sprintf('%.5f, %.5f', $lat, $lng),
                        'start_lat' => $lat, 'start_lng' => $lng,
                        'dist_km' => 0.0, 'max_spd' => $spd, 'spd_sum' => $spd, 'spd_cnt' => 1,
                    ];
                } else {
                    $curTrip['dist_km'] += $segKm;
                    if ($spd > $curTrip['max_spd']) $curTrip['max_spd'] = $spd;
                    $curTrip['spd_sum'] += $spd;
                    $curTrip['spd_cnt']++;
                }
                $curTrip['end_ts'] = $ts;
                $curTrip['end_time'] = $dt;
                $curTrip['end_addr'] = $loc ?: sprintf('%.5f, %.5f', $lat, $lng);
                $curTrip['end_lat'] = $lat;
                $curTrip['end_lng'] = $lng;
            } else {
                if ($inTrip && $curTrip !== null && ($ts - $curTrip['end_ts']) >= 180) {
                    $trips[] = self::finalizeLocalTrip($dev, $curTrip);
                    $inTrip = false;
                    $curTrip = null;
                }
                if (!$inStop) {
                    $inStop = true;
                    $curStop = [
                        'start_ts' => $ts, 'start_time' => $dt, 'lat' => $lat, 'lng' => $lng,
                        'addr' => $loc ?: sprintf('%.5f, %.5f', $lat, $lng),
                    ];
                }
                $curStop['end_ts'] = $ts;
                $curStop['end_time'] = $dt;
            }

            $prev = ['ts' => $ts, 'lat' => $lat, 'lng' => $lng];
        }

        if ($inTrip && $curTrip !== null) {
            $trips[] = self::finalizeLocalTrip($dev, $curTrip);
        }
        if ($inStop && $curStop !== null) {
            $dur = max(0, $curStop['end_ts'] - $curStop['start_ts']);
            if ($dur >= 120) {
                $stops[] = self::finalizeLocalStop($dev, $curStop, $curStop['end_time'], $dur);
            }
        }

        $avgSpeed = $movingSec > 0 ? round(($totalKm / ($movingSec / 3600)), 2) : ($speedCnt > 0 ? round($speedSum / $speedCnt, 2) : 0.0);

        return [
            'source' => $dev['provider'],
            'trips'  => $trips,
            'stops'  => $stops,
            'route'  => $route,
            'events' => [],
            'summary'=> [
                'bus_id'          => $dev['id'],
                'bus_code'        => $dev['bus_code'],
                'registration_no' => $dev['registration_no'],
                'short_reg'       => $dev['short_reg'],
                'provider'        => $dev['provider'],
                'provider_label'  => $dev['provider_label'],
                'device_status'   => $dev['device_status'],
                'distance_km'     => round($totalKm, 2),
                'running_seconds' => $movingSec,
                'running_fmt'     => self::formatDuration($movingSec),
                'stop_seconds'    => $stopSec,
                'stop_fmt'        => self::formatDuration($stopSec),
                'engine_seconds'  => $movingSec,
                'engine_fmt'      => self::formatDuration($movingSec),
                'trips_count'     => count($trips),
                'stops_count'     => count($stops),
                'avg_speed_kmh'   => $avgSpeed,
                'max_speed_kmh'   => round($maxSpeed, 2),
                'start_odometer'  => null,
                'end_odometer'    => null,
                'points_count'    => count($pts),
            ],
        ];
    }

    private static function finalizeLocalTrip(array $dev, array $t): array
    {
        $dur = max(0, (int)$t['end_ts'] - (int)$t['start_ts']);
        $avg = $dur > 0 ? round(($t['dist_km'] / ($dur / 3600)), 2) : round($t['spd_sum'] / max(1, $t['spd_cnt']), 2);
        return [
            'bus_id'          => $dev['id'],
            'device'          => $dev['short_reg'],
            'date'            => substr($t['start_time'], 0, 10),
            'start_time'      => $t['start_time'],
            'start_time_fmt'  => self::fmtDisplayDt($t['start_time']),
            'end_time'        => $t['end_time'],
            'end_time_fmt'    => self::fmtDisplayDt($t['end_time']),
            'distance_km'     => round($t['dist_km'], 2),
            'avg_speed_kmh'   => $avg,
            'max_speed_kmh'   => round($t['max_spd'], 2),
            'duration_sec'    => $dur,
            'duration_fmt'    => self::formatDuration($dur),
            'engine_fmt'      => self::formatDuration($dur),
            'start_address'   => $t['start_addr'],
            'end_address'     => $t['end_addr'],
            'start_lat'       => $t['start_lat'],
            'start_lng'       => $t['start_lng'],
            'end_lat'         => $t['end_lat'],
            'end_lng'         => $t['end_lng'],
            'source'          => $dev['provider'],
        ];
    }

    private static function finalizeLocalStop(array $dev, array $s, string $endDt, int $dur): array
    {
        return [
            'bus_id'         => $dev['id'],
            'device'         => $dev['short_reg'],
            'date'           => substr($s['start_time'], 0, 10),
            'start_time'     => $s['start_time'],
            'start_time_fmt' => self::fmtDisplayDt($s['start_time']),
            'end_time'       => $endDt,
            'end_time_fmt'   => self::fmtDisplayDt($endDt),
            'duration_sec'   => $dur,
            'duration_fmt'   => self::formatDuration($dur),
            'engine_fmt'     => '—',
            'address'        => $s['addr'],
            'lat'            => $s['lat'],
            'lng'            => $s['lng'],
            'source'         => $dev['provider'],
        ];
    }

    /**
     * Normalizes a single Traccar bus report dataset.
     */
    private static function fetchDeviceBundle(array $dev, array $range, string $need = 'all', bool $force = false, int $timeout = 12): array
    {
        if ($dev['provider'] !== 'lankagps' || !$dev['traccar_id']) {
            return self::computeFromLocalDb($dev, $range);
        }

        $tid = (int)$dev['traccar_id'];
        $trips = [];
        $stops = [];
        $events = [];
        $route = [];
        $sumRow = null;
        $errors = [];

        if ($need === 'all' || in_array($need, ['trips', 'combined', 'summary', 'chart', 'dashboard'], true)) {
            $r = self::fetchTraccarReport('trips', $tid, $range, $force, $timeout);
            if ($r['ok']) {
                foreach ($r['data'] as $t) {
                    $stDt = self::toColombo((string)($t['startTime'] ?? ''));
                    $enDt = self::toColombo((string)($t['endTime'] ?? ''));
                    $durSec = (int)round(((float)($t['duration'] ?? 0)) / 1000);
                    if ($durSec <= 0 && $stDt && $enDt) {
                        $durSec = max(0, (int)strtotime($enDt) - (int)strtotime($stDt));
                    }
                    $distKm = round(((float)($t['distance'] ?? 0)) / 1000, 2);
                    $avgKmh = round(((float)($t['averageSpeed'] ?? 0)) * 1.852, 2);
                    $maxKmh = round(((float)($t['maxSpeed'] ?? 0)) * 1.852, 2);
                    $trips[] = [
                        'bus_id'          => $dev['id'],
                        'device'          => $dev['short_reg'],
                        'date'            => substr($stDt, 0, 10),
                        'start_time'      => $stDt,
                        'start_time_fmt'  => self::fmtDisplayDt($stDt),
                        'end_time'        => $enDt,
                        'end_time_fmt'    => self::fmtDisplayDt($enDt),
                        'distance_km'     => $distKm,
                        'avg_speed_kmh'   => $avgKmh,
                        'max_speed_kmh'   => $maxKmh,
                        'duration_sec'    => $durSec,
                        'duration_fmt'    => self::formatDuration($durSec),
                        'engine_fmt'      => $durSec > 0 ? self::formatDuration($durSec) : '—',
                        'start_address'   => trim((string)($t['startAddress'] ?? '')) ?: sprintf('%.5f, %.5f', (float)($t['startLat'] ?? 0), (float)($t['startLon'] ?? 0)),
                        'end_address'     => trim((string)($t['endAddress'] ?? '')) ?: sprintf('%.5f, %.5f', (float)($t['endLat'] ?? 0), (float)($t['endLon'] ?? 0)),
                        'start_lat'       => isset($t['startLat']) ? (float)$t['startLat'] : null,
                        'start_lng'       => isset($t['startLon']) ? (float)$t['startLon'] : null,
                        'end_lat'         => isset($t['endLat']) ? (float)$t['endLat'] : null,
                        'end_lng'         => isset($t['endLon']) ? (float)$t['endLon'] : null,
                        'start_odometer'  => isset($t['startOdometer']) ? round(((float)$t['startOdometer']) / 1000, 1) : null,
                        'end_odometer'    => isset($t['endOdometer']) ? round(((float)$t['endOdometer']) / 1000, 1) : null,
                        'source'          => 'lankagps',
                    ];
                }
            } else {
                $errors[] = $r['error'] ?? 'trips failed';
            }
        }

        if ($need === 'all' || in_array($need, ['stops', 'combined', 'summary', 'chart', 'dashboard'], true)) {
            $r = self::fetchTraccarReport('stops', $tid, $range, $force, $timeout);
            if ($r['ok']) {
                foreach ($r['data'] as $s) {
                    $stDt = self::toColombo((string)($s['startTime'] ?? ''));
                    $enDt = self::toColombo((string)($s['endTime'] ?? ''));
                    $durSec = (int)round(((float)($s['duration'] ?? 0)) / 1000);
                    if ($durSec <= 0 && $stDt && $enDt) {
                        $durSec = max(0, (int)strtotime($enDt) - (int)strtotime($stDt));
                    }
                    $engSec = (int)round(((float)($s['engineHours'] ?? 0)) / 1000);
                    $stops[] = [
                        'bus_id'         => $dev['id'],
                        'device'         => $dev['short_reg'],
                        'date'           => substr($stDt, 0, 10),
                        'start_time'     => $stDt,
                        'start_time_fmt' => self::fmtDisplayDt($stDt),
                        'end_time'       => $enDt,
                        'end_time_fmt'   => self::fmtDisplayDt($enDt),
                        'duration_sec'   => $durSec,
                        'duration_fmt'   => self::formatDuration($durSec),
                        'engine_fmt'     => $engSec > 0 ? self::formatDuration($engSec) : '0s',
                        'address'        => trim((string)($s['address'] ?? '')) ?: sprintf('%.5f, %.5f', (float)($s['latitude'] ?? 0), (float)($s['longitude'] ?? 0)),
                        'lat'            => isset($s['latitude']) ? (float)$s['latitude'] : null,
                        'lng'            => isset($s['longitude']) ? (float)$s['longitude'] : null,
                        'source'         => 'lankagps',
                    ];
                }
            } else {
                $errors[] = $r['error'] ?? 'stops failed';
            }
        }

        if ($need === 'all' || in_array($need, ['summary', 'combined', 'chart', 'dashboard'], true)) {
            $r = self::fetchTraccarReport('summary', $tid, $range, $force, $timeout);
            if ($r['ok'] && !empty($r['data'][0])) {
                $sumRow = $r['data'][0];
            }
        }

        if ($need === 'all' || in_array($need, ['events', 'combined'], true)) {
            $r = self::fetchTraccarReport('events', $tid, $range, $force, $timeout);
            if ($r['ok']) {
                foreach ($r['data'] as $ev) {
                    $evDt = self::toColombo((string)($ev['eventTime'] ?? ''));
                    $events[] = [
                        'bus_id'    => $dev['id'],
                        'device'    => $dev['short_reg'],
                        'time'      => $evDt,
                        'time_fmt'  => self::fmtDisplayDt($evDt),
                        'type'      => (string)($ev['type'] ?? 'event'),
                        'details'   => !empty($ev['attributes']) ? json_encode($ev['attributes'], JSON_UNESCAPED_UNICODE) : '—',
                        'source'    => 'lankagps',
                    ];
                }
            }
        }

        if ($need === 'all' || in_array($need, ['route', 'replay', 'logs', 'chart'], true)) {
            $r = self::fetchTraccarReport('route', $tid, $range, $force, $timeout);
            if ($r['ok']) {
                $allPts = $r['data'];
                $step = count($allPts) > 1500 ? (int)ceil(count($allPts) / 1500) : 1;
                foreach ($allPts as $idx => $p) {
                    if ($need !== 'logs' && $step > 1 && ($idx % $step !== 0) && $idx !== count($allPts) - 1) {
                        continue;
                    }
                    $fixIso = (string)($p['fixTime'] ?? $p['deviceTime'] ?? $p['serverTime'] ?? '');
                    $dt = $fixIso !== '' ? self::toColombo($fixIso) : '';
                    $attrs = is_array($p['attributes'] ?? null) ? $p['attributes'] : [];
                    $route[] = [
                        'bus_id'     => $dev['id'],
                        'device'     => $dev['short_reg'],
                        'time'       => $dt,
                        'time_fmt'   => self::fmtDisplayDt($dt),
                        'lat'        => round((float)($p['latitude'] ?? 0), 6),
                        'lng'        => round((float)($p['longitude'] ?? 0), 6),
                        'speed_kmh'  => round(((float)($p['speed'] ?? 0)) * 1.852, 2),
                        'heading'    => isset($p['course']) ? round((float)$p['course'], 1) : null,
                        'ignition'   => !empty($attrs['ignition']),
                        'motion'     => !empty($attrs['motion']),
                        'satellites' => isset($attrs['sat']) ? (int)$attrs['sat'] : null,
                        'odometer_km'=> isset($attrs['totalDistance']) ? round(((float)$attrs['totalDistance']) / 1000, 1) : null,
                        'address'    => trim((string)($p['address'] ?? '')) ?: sprintf('%.5f, %.5f', (float)($p['latitude'] ?? 0), (float)($p['longitude'] ?? 0)),
                        'source'     => 'lankagps',
                        'status'     => !empty($attrs['motion']) ? 'moving' : (!empty($attrs['ignition']) ? 'idle' : 'parked'),
                    ];
                    if ($need === 'logs' && count($route) >= 600) {
                        break;
                    }
                }
            }
        }

        // Fall back to local DB if Traccar API failed completely
        if ($errors && !$trips && !$stops && !$sumRow) {
            $local = self::computeFromLocalDb($dev, $range);
            $local['warning'] = 'Traccar API unavailable (' . implode('; ', array_unique($errors)) . '); showing local GPS history.';
            return $local;
        }

        $tripDist = array_sum(array_column($trips, 'distance_km'));
        $tripDur = array_sum(array_column($trips, 'duration_sec'));
        $stopDur = array_sum(array_column($stops, 'duration_sec'));
        $sumDist = $sumRow ? round(((float)($sumRow['distance'] ?? 0)) / 1000, 2) : $tripDist;
        $sumEng = $sumRow ? (int)round(((float)($sumRow['engineHours'] ?? 0)) / 1000) : 0;
        $avgKmh = $sumRow ? round(((float)($sumRow['averageSpeed'] ?? 0)) * 1.852, 2)
            : ($tripDur > 0 ? round($tripDist / ($tripDur / 3600), 2) : 0.0);
        $maxKmh = $sumRow ? round(((float)($sumRow['maxSpeed'] ?? 0)) * 1.852, 2)
            : ($trips ? max(array_column($trips, 'max_speed_kmh')) : 0.0);

        $summary = [
            'bus_id'          => $dev['id'],
            'bus_code'        => $dev['bus_code'],
            'registration_no' => $dev['registration_no'],
            'short_reg'       => $dev['short_reg'],
            'provider'        => 'lankagps',
            'provider_label'  => 'LankaGPS (Traccar)',
            'device_status'   => $dev['device_status'],
            'distance_km'     => round(max($sumDist, $tripDist), 2),
            'running_seconds' => $tripDur,
            'running_fmt'     => self::formatDuration($tripDur),
            'stop_seconds'    => $stopDur,
            'stop_fmt'        => self::formatDuration($stopDur),
            'engine_seconds'  => $sumEng > 0 ? $sumEng : $tripDur,
            'engine_fmt'      => self::formatDuration($sumEng > 0 ? $sumEng : $tripDur),
            'trips_count'     => count($trips),
            'stops_count'     => count($stops),
            'avg_speed_kmh'   => $avgKmh,
            'max_speed_kmh'   => $maxKmh,
            'start_odometer'  => $sumRow && isset($sumRow['startOdometer']) ? round(((float)$sumRow['startOdometer']) / 1000, 1) : null,
            'end_odometer'    => $sumRow && isset($sumRow['endOdometer']) ? round(((float)$sumRow['endOdometer']) / 1000, 1) : null,
            'points_count'    => count($route),
        ];

        return [
            'source'  => 'lankagps',
            'trips'   => $trips,
            'stops'   => $stops,
            'events'  => $events,
            'route'   => $route,
            'summary' => $summary,
        ];
    }

    /**
     * Public report API for `admin/settings/gps-reports.php` & `api/gps-reports.php`.
     */
    public static function getReport(string $type, string $busFilter, string $period, ?string $from = null, ?string $to = null, bool $force = false): array
    {
        $validTypes = ['combined', 'route', 'events', 'trips', 'stops', 'summary', 'chart', 'replay', 'logs'];
        if (!in_array($type, $validTypes, true)) {
            $type = 'trips';
        }
        $range = self::resolveRange($period, $from, $to);
        $devices = self::getDevices($force);
        $selected = [];

        if ($busFilter === 'all' || $busFilter === '' || $busFilter === '0') {
            $selected = array_values(array_filter($devices, static fn($d) => $d['provider'] !== 'none'));
            if (!$selected) {
                $selected = $devices;
            }
        } else {
            $bid = (int)$busFilter;
            foreach ($devices as $d) {
                if ($d['id'] === $bid) {
                    $selected[] = $d;
                    break;
                }
            }
        }

        $trips = [];
        $stops = [];
        $events = [];
        $route = [];
        $busSummaries = [];
        $warnings = [];
        $dateWise = [];

        foreach ($selected as $dev) {
            $bundle = self::fetchDeviceBundle($dev, $range, $type, $force, 12);
            if (!empty($bundle['warning'])) {
                $warnings[] = $dev['short_reg'] . ': ' . $bundle['warning'];
            }
            $busSummaries[] = $bundle['summary'];
            $trips = array_merge($trips, $bundle['trips']);
            $stops = array_merge($stops, $bundle['stops']);
            $events = array_merge($events, $bundle['events']);
            $route = array_merge($route, $bundle['route']);

            // Build date-wise totals per bus
            foreach ($bundle['trips'] as $t) {
                $dk = $t['date'] . '|' . $dev['id'];
                if (!isset($dateWise[$dk])) {
                    $dateWise[$dk] = [
                        'date' => $t['date'], 'bus_id' => $dev['id'], 'device' => $dev['short_reg'],
                        'distance_km' => 0.0, 'running_sec' => 0, 'stop_sec' => 0,
                        'trips_count' => 0, 'stops_count' => 0, 'max_speed_kmh' => 0.0, 'spd_weighted' => 0.0,
                    ];
                }
                $dateWise[$dk]['distance_km'] += $t['distance_km'];
                $dateWise[$dk]['running_sec'] += $t['duration_sec'];
                $dateWise[$dk]['trips_count']++;
                $dateWise[$dk]['spd_weighted'] += ($t['avg_speed_kmh'] * max(1, $t['duration_sec']));
                if ($t['max_speed_kmh'] > $dateWise[$dk]['max_speed_kmh']) {
                    $dateWise[$dk]['max_speed_kmh'] = $t['max_speed_kmh'];
                }
            }
            foreach ($bundle['stops'] as $s) {
                $dk = $s['date'] . '|' . $dev['id'];
                if (!isset($dateWise[$dk])) {
                    $dateWise[$dk] = [
                        'date' => $s['date'], 'bus_id' => $dev['id'], 'device' => $dev['short_reg'],
                        'distance_km' => 0.0, 'running_sec' => 0, 'stop_sec' => 0,
                        'trips_count' => 0, 'stops_count' => 0, 'max_speed_kmh' => 0.0, 'spd_weighted' => 0.0,
                    ];
                }
                $dateWise[$dk]['stop_sec'] += $s['duration_sec'];
                $dateWise[$dk]['stops_count']++;
            }
        }

        usort($trips, static fn($a, $b) => strcmp($a['start_time'], $b['start_time']));
        usort($stops, static fn($a, $b) => strcmp($a['start_time'], $b['start_time']));
        usort($events, static fn($a, $b) => strcmp($b['time'], $a['time']));

        $dailyRows = array_values(array_map(static function (array $d): array {
            $avg = $d['running_sec'] > 0 ? round($d['distance_km'] / ($d['running_sec'] / 3600), 2) : 0.0;
            return [
                'date'          => $d['date'],
                'bus_id'        => $d['bus_id'],
                'device'        => $d['device'],
                'distance_km'   => round($d['distance_km'], 2),
                'running_sec'   => $d['running_sec'],
                'running_fmt'   => self::formatDuration($d['running_sec']),
                'stop_sec'      => $d['stop_sec'],
                'stop_fmt'      => self::formatDuration($d['stop_sec']),
                'trips_count'   => $d['trips_count'],
                'stops_count'   => $d['stops_count'],
                'avg_speed_kmh' => $avg,
                'max_speed_kmh' => round($d['max_speed_kmh'], 2),
            ];
        }, $dateWise));
        usort($dailyRows, static fn($a, $b) => strcmp($b['date'] . $a['device'], $a['date'] . $b['device']));

        $totDist = round(array_sum(array_column($busSummaries, 'distance_km')), 2);
        $totRun = (int)array_sum(array_column($busSummaries, 'running_seconds'));
        $totStop = (int)array_sum(array_column($busSummaries, 'stop_seconds'));
        $totTrips = (int)array_sum(array_column($busSummaries, 'trips_count'));
        $totStops = (int)array_sum(array_column($busSummaries, 'stops_count'));
        $totAvg = $totRun > 0 ? round($totDist / ($totRun / 3600), 2) : 0.0;
        $totMax = $busSummaries ? max(array_column($busSummaries, 'max_speed_kmh')) : 0.0;

        return [
            'ok'            => true,
            'type'          => $type,
            'range'         => $range,
            'devices'       => $devices,
            'warnings'      => $warnings,
            'totals'        => [
                'distance_km'   => $totDist,
                'running_sec'   => $totRun,
                'running_fmt'   => self::formatDuration($totRun),
                'stop_sec'      => $totStop,
                'stop_fmt'      => self::formatDuration($totStop),
                'trips_count'   => $totTrips,
                'stops_count'   => $totStops,
                'avg_speed_kmh' => $totAvg,
                'max_speed_kmh' => round($totMax, 2),
            ],
            'bus_summaries' => $busSummaries,
            'daily_rows'    => $dailyRows,
            'trips'         => $trips,
            'stops'         => $stops,
            'events'        => $events,
            'route'         => $route,
        ];
    }

    /**
     * Compact cached fleet telemetry summary for the main ERP Dashboard.
     */
    public static function getDashboardFleetMetrics(string $period, ?string $from = null, ?string $to = null, ?int $busId = null): array
    {
        $range = self::resolveRange($period, $from, $to);
        $devices = self::getDevices(false);
        $rows = [];
        $totKm = 0.0;
        $totRun = 0;
        $totStop = 0;
        $totTrips = 0;

        foreach ($devices as $dev) {
            if ($busId && $dev['id'] !== $busId) {
                continue;
            }
            if ($dev['provider'] === 'none') {
                $rows[] = [
                    'bus_id'          => $dev['id'],
                    'bus_code'        => $dev['bus_code'],
                    'registration_no' => $dev['registration_no'],
                    'short_reg'       => $dev['short_reg'],
                    'provider'        => 'none',
                    'provider_label'  => 'No GPS Device',
                    'device_status'   => 'none',
                    'distance_km'     => 0.0,
                    'running_seconds' => 0,
                    'running_fmt'     => '—',
                    'stop_seconds'    => 0,
                    'stop_fmt'        => '—',
                    'avg_speed_kmh'   => 0.0,
                    'max_speed_kmh'   => 0.0,
                    'trips_count'     => 0,
                    'stops_count'     => 0,
                ];
                continue;
            }
            // Fast 6s timeout so dashboard stays snappy
            $b = self::fetchDeviceBundle($dev, $range, 'dashboard', false, 6);
            $s = $b['summary'];
            $totKm += $s['distance_km'];
            $totRun += $s['running_seconds'];
            $totStop += $s['stop_seconds'];
            $totTrips += $s['trips_count'];
            $rows[] = $s;
        }

        return [
            'range'   => $range,
            'totals'  => [
                'distance_km'   => round($totKm, 2),
                'running_sec'   => $totRun,
                'running_fmt'   => self::formatDuration($totRun),
                'stop_sec'      => $totStop,
                'stop_fmt'      => self::formatDuration($totStop),
                'trips_count'   => $totTrips,
                'avg_speed_kmh' => $totRun > 0 ? round($totKm / ($totRun / 3600), 2) : 0.0,
            ],
            'buses'   => $rows,
        ];
    }
}
