<?php
/**
 * FOGWinDeploy - FOG 1.8 Management Page (Direct SSO Link + User Allow-List)
 */

namespace FOG\Plugins\Fogwindeploy\Pages;

use FOG\Base\FOGPage;

class FogWinDeployPage extends FOGPage
{
    public $node = 'fogwindeploy';

    private const APP_DATA = '/opt/fog-windeploy/data';

    public function __construct($name = '')
    {
        $this->name = 'FOGWinDeploy';
        parent::__construct($name);
        // Replace default "List All / Create New" submenus with a single Settings entry
        $this->menu = [
            'index' => 'Settings',
        ];
    }

    private function getCurrentFogUsername(): string
    {
        foreach ([self::$FOGUser ?? null, self::$currentUser ?? null] as $obj) {
            if (is_object($obj) && method_exists($obj, 'get')) {
                $name = trim((string)$obj->get('name'));
                if ($name !== '') {
                    return $name;
                }
            }
        }
        return trim((string)($_SESSION['FOG_USER'] ?? $_SESSION['uname'] ?? ''));
    }

    private function buildSsoUrl(string $username): string
    {
        $secretPath = self::APP_DATA . '/sso.secret';
        if ($username === '' || !is_file($secretPath)) {
            return '/fogwindeploy/';
        }
        $secret = trim((string)file_get_contents($secretPath));
        $payload = json_encode(['user' => $username, 'exp' => time() + 120]);
        $b64 = rtrim(strtr(base64_encode((string)$payload), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $b64, $secret);
        return '/fogwindeploy/login.php?sso=' . urlencode($b64 . '.' . $sig);
    }

    private function fetchFogUsers(): array
    {
        $names = [];
        try {
            $db = self::$DB ?? null;
            if ($db && method_exists($db, 'query')) {
                $res = $db->query('SELECT uName FROM users ORDER BY uName');
                if (is_object($res) && method_exists($res, 'fetch')) {
                    $fetched = $res->fetch(\PDO::FETCH_ASSOC, 'fetch_all');
                    if (is_object($fetched) && method_exists($fetched, 'get')) {
                        $list = $fetched->get('uName');
                        if (is_array($list)) {
                            $names = $list;
                        }
                    } elseif (is_array($fetched)) {
                        foreach ($fetched as $row) {
                            if (is_array($row) && !empty($row['uName'])) {
                                $names[] = (string)$row['uName'];
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback below
        }

        if (empty($names)) {
            try {
                $userObj = self::getClass('User');
                if ($userObj && method_exists($userObj, 'getManager')) {
                    foreach ($userObj->getManager()->find() as $u) {
                        if (is_object($u) && method_exists($u, 'get')) {
                            $n = trim((string)$u->get('name'));
                            if ($n !== '') {
                                $names[] = $n;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Ignore
            }
        }

        $names = array_values(array_unique(array_filter(array_map('trim', $names))));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $names;
    }

    public function index(...$args)
    {
        $settingsFile = self::APP_DATA . '/settings.json';
        $settings = is_file($settingsFile) ? (json_decode((string)file_get_contents($settingsFile), true) ?: []) : [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fwd_save_users'])) {
            if (isset($_POST['allowed_users_text'])) {
                $selected = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$_POST['allowed_users_text']))));
            } else {
                $selected = array_values(array_filter(array_map('trim', (array)($_POST['allowed_users'] ?? []))));
            }
            $settings['allowed_fog_users'] = $selected;
            @file_put_contents(
                $settingsFile,
                json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
                LOCK_EX
            );
            $this->setMessage('FOGWinDeploy allowed users updated.');
        }

        $currentUser = $this->getCurrentFogUsername();
        $ssoUrl = $this->buildSsoUrl($currentUser);
        $allowed = array_map('strtolower', (array)($settings['allowed_fog_users'] ?? []));
        $userNames = $this->fetchFogUsers();

        echo '<div class="panel panel-info">';
        echo '<div class="panel-heading"><h4>FOGWinDeploy — Windows ISO &amp; Provisioning Studio</h4></div>';
        echo '<div class="panel-body">';
        echo '<p><a class="btn btn-info" href="' . htmlspecialchars($ssoUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank">';
        echo '<i class="fa fa-external-link"></i> Open FOGWinDeploy (SSO)</a></p>';
        echo '<hr>';
        echo '<h5>Allowed FOG Users</h5>';
        echo '<p class="text-muted">If none are selected, any authenticated FOG user can access FOGWinDeploy.</p>';
        echo '<form method="post">';
        if (!empty($userNames)) {
            foreach ($userNames as $uName) {
                $checked = in_array(strtolower($uName), $allowed, true) ? 'checked' : '';
                echo '<label style="display:block;font-weight:normal;">';
                echo '<input type="checkbox" name="allowed_users[]" value="' . htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') . '" ' . $checked . '> ';
                echo htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') . '</label>';
            }
        } else {
            echo '<p class="text-muted">Could not fetch FOG users automatically. Enter allowed usernames (one per line):</p>';
            echo '<textarea name="allowed_users_text" class="form-control" rows="4">' . htmlspecialchars(implode("\n", (array)($settings['allowed_fog_users'] ?? [])), ENT_QUOTES, 'UTF-8') . '</textarea>';
        }
        echo '<br><button type="submit" name="fwd_save_users" class="btn btn-primary">Save Allowed Users</button>';
        echo '</form></div></div>';
    }
}
