<?php
// api/twitch-channels.php — Raumdock
// Liefert je Twitch-Login das Profilbild, den meistgesehenen Clip und den Live-Status.
// Serverseitig, damit keine Twitch-Credentials im Client landen.
// Antwort: { "channels": { "<login>": { login, name, avatar, url, clip|null } }, "live": ["<login>", ...] }
//
// Zwei Caches mit verschiedener Lebensdauer:
//   Profil + Clip  -> cache/twitch-channels.json, TTL RDOC_TWITCH_CHANNELS_CACHE_TTL (6 h)
//   Live-Status    -> cache/twitch-live.json,     TTL RDOC_TWITCH_LIVE_CACHE_TTL (60 s)
// Der App-Token liegt in cache/twitch-token.json und wird bis kurz vor Ablauf wiederverwendet.

header('Content-Type: application/json');
header('Cache-Control: no-store, must-revalidate');

// ---- simple .env loader (KEY=VALUE per line)
function env_get($key, $default = null) {
  $v = getenv($key);
  if ($v !== false && $v !== '') return $v;
  $envPath = __DIR__ . '/.env';
  if (is_readable($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
      if (strpos(trim($line), '#') === 0) continue;
      if (!str_contains($line, '=')) continue;
      [$k, $val] = array_map('trim', explode('=', $line, 2));
      if ($k === $key) return $val;
    }
  }
  return $default;
}

$CLIENT_ID      = env_get('TWITCH_CLIENT_ID', '');
$CLIENT_SECRET  = env_get('TWITCH_CLIENT_SECRET', '');
$ALLOWED_ORIGIN = env_get('ALLOWED_ORIGIN', 'https://raumdock.org');
$TTL_META       = (int) env_get('RDOC_TWITCH_CHANNELS_CACHE_TTL', 21600); // 6 h
$TTL_LIVE       = (int) env_get('RDOC_TWITCH_LIVE_CACHE_TTL', 60);        // 1 min

header('Access-Control-Allow-Origin: ' . $ALLOWED_ORIGIN);

$CACHE_DIR = __DIR__ . '/cache';

function cache_read($file) {
  $p = $GLOBALS['CACHE_DIR'] . '/' . $file;
  if (!is_readable($p)) return [];
  $j = json_decode((string) file_get_contents($p), true);
  return is_array($j) ? $j : [];
}

function cache_write($file, $data) {
  $dir = $GLOBALS['CACHE_DIR'];
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!is_dir($dir) || !is_writable($dir)) return;
  @file_put_contents($dir . '/' . $file, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function json_out($channels, $live) {
  echo json_encode(
    ['channels' => (object) $channels, 'live' => array_values($live)],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
  );
  exit;
}

function payload_from_cache($logins, $meta, $liveCache) {
  $out = [];
  foreach ($logins as $l) if (!empty($meta[$l]['data'])) $out[$l] = $meta[$l]['data'];
  json_out($out, array_intersect($liveCache['live'] ?? [], $logins));
}

// ---- Eingabe: ?logins[]=foo&logins[]=bar
$raw = $_GET['logins'] ?? [];
if (!is_array($raw)) $raw = [$raw];
$logins = [];
foreach ($raw as $l) {
  $l = strtolower(trim((string) $l));
  if (preg_match('/^[a-z0-9_]{3,25}$/', $l)) $logins[$l] = true;
}
$logins = array_slice(array_keys($logins), 0, 40);
if (!$logins) json_out([], []);

$now       = time();
$meta      = cache_read('twitch-channels.json');
$liveCache = cache_read('twitch-live.json');

// Was aus dem Cache reicht, was neu geholt werden muss
$staleMeta = [];
foreach ($logins as $l) {
  if (!isset($meta[$l]['ts']) || ($now - (int) $meta[$l]['ts']) >= $TTL_META) $staleMeta[] = $l;
}
// Der Live-Cache gilt nur, wenn er die angefragten Logins auch abdeckt.
// Sonst meldet ein Request nach einem Kanal alle anderen faelschlich offline.
$liveFresh = isset($liveCache['ts'])
  && ($now - (int) $liveCache['ts']) < $TTL_LIVE
  && !array_diff($logins, $liveCache['logins'] ?? []);

if (!$CLIENT_ID || !$CLIENT_SECRET) payload_from_cache($logins, $meta, $liveCache);
if (!$staleMeta && $liveFresh)      payload_from_cache($logins, $meta, $liveCache);

// ---- App-Token, wiederverwendet solange gueltig
function twitch_token($id, $secret) {
  $tok = cache_read('twitch-token.json');
  if (!empty($tok['token']) && isset($tok['exp']) && time() < (int) $tok['exp']) return $tok['token'];

  $ch = curl_init('https://id.twitch.tv/oauth2/token');
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
      'client_id' => $id,
      'client_secret' => $secret,
      'grant_type' => 'client_credentials',
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
  ]);
  $res = curl_exec($ch);
  curl_close($ch);
  $j = json_decode((string) $res, true);
  $token = $j['access_token'] ?? '';
  // 5 min Sicherheitsabstand zum Ablauf
  if ($token) cache_write('twitch-token.json', [
    'token' => $token,
    'exp'   => time() + max(60, (int) ($j['expires_in'] ?? 3600) - 300),
  ]);
  return $token;
}

function helix_get($url, $id, $token) {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER => ["Client-Id: $id", "Authorization: Bearer $token"],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
  ]);
  $res = curl_exec($ch);
  curl_close($ch);
  $j = json_decode((string) $res, true);
  return is_array($j) ? $j : [];
}

$token = twitch_token($CLIENT_ID, $CLIENT_SECRET);
if (!$token) payload_from_cache($logins, $meta, $liveCache);

// ---- Live-Status: ein Request fuer alle Logins, kurze TTL
if (!$liveFresh) {
  $qs = implode('&', array_map(fn($l) => 'user_login=' . rawurlencode($l), $logins));
  $streams = helix_get('https://api.twitch.tv/helix/streams?' . $qs, $CLIENT_ID, $token);
  $live = [];
  foreach ($streams['data'] ?? [] as $s) {
    $l = strtolower($s['user_login'] ?? '');
    if ($l) $live[] = $l;
  }
  // Abgefragte Logins mitschreiben, damit ein spaeterer Request mit mehr
  // Kanälen den Cache nicht faelschlich als vollstaendig ansieht.
  $liveCache = ['ts' => $now, 'logins' => array_values($logins), 'live' => $live];
  cache_write('twitch-live.json', $liveCache);
}

// ---- Profile (bis 100 Logins pro Request, hier immer eine Runde)
if ($staleMeta) {
  $qs    = implode('&', array_map(fn($l) => 'login=' . rawurlencode($l), $staleMeta));
  $users = helix_get('https://api.twitch.tv/helix/users?' . $qs, $CLIENT_ID, $token);

  $byId = [];
  foreach ($users['data'] ?? [] as $u) {
    $login = strtolower($u['login'] ?? '');
    if (!$login) continue;
    $byId[$u['id']] = [
      'login'  => $login,
      'name'   => $u['display_name'] ?? $login,
      'avatar' => $u['profile_image_url'] ?? '',
      'url'    => 'https://www.twitch.tv/' . $login,
      'clip'   => null,
    ];
  }

  // Top-Clip je Kanal, parallel — helix/clips nimmt nur eine broadcaster_id
  if ($byId) {
    $multi   = curl_multi_init();
    $handles = [];
    foreach ($byId as $bid => $_ignored) {
      $ch = curl_init('https://api.twitch.tv/helix/clips?broadcaster_id=' . rawurlencode($bid) . '&first=1');
      curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => ["Client-Id: $CLIENT_ID", "Authorization: Bearer $token"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
      ]);
      curl_multi_add_handle($multi, $ch);
      $handles[$bid] = $ch;
    }
    $running = null;
    do {
      curl_multi_exec($multi, $running);
      if ($running) curl_multi_select($multi, 1.0);
    } while ($running > 0);

    foreach ($handles as $bid => $ch) {
      $j = json_decode((string) curl_multi_getcontent($ch), true);
      curl_multi_remove_handle($multi, $ch);
      curl_close($ch);
      $c = $j['data'][0] ?? null;
      if (!$c || empty($c['id'])) continue;
      $byId[$bid]['clip'] = [
        'slug'     => $c['id'],
        'title'    => $c['title'] ?? '',
        'duration' => (float) ($c['duration'] ?? 0),
        'views'    => (int) ($c['view_count'] ?? 0),
      ];
    }
    curl_multi_close($multi);
  }

  // Cache schreiben. Auch ein Login ohne Treffer bekommt einen Zeitstempel,
  // damit ein toter Kanal nicht bei jedem Request neu abgefragt wird.
  $hit = [];
  foreach ($byId as $entry) {
    $meta[$entry['login']] = ['ts' => $now, 'data' => $entry];
    $hit[$entry['login']] = true;
  }
  foreach ($staleMeta as $l) {
    if (!isset($hit[$l])) $meta[$l] = ['ts' => $now, 'data' => $meta[$l]['data'] ?? null];
  }
  cache_write('twitch-channels.json', $meta);
}

payload_from_cache($logins, $meta, $liveCache);
