<?php

namespace App\Services\Setup;

/**
 * Probe a directory from the submitted wizard values (plain bind password,
 * in memory only). Reported messages come from ldap_error() with the
 * password scrubbed out; nothing here is ever logged with credentials.
 */
class AdConnectionTester
{
    /**
     * @param  array<string, mixed>  $values  dc_hosts, port, security_mode,
     *                                        base_dn, user_filter, bind_dn, bind_password
     * @return array{ok: bool, message: string}
     */
    public function test(array $values): array
    {
        if (! extension_loaded('ldap')) {
            return ['ok' => false, 'message' => 'PHP ldap extension is not loaded.'];
        }

        $bindPassword = (string) ($values['bind_password'] ?? '');
        $hosts = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) ($values['dc_hosts'] ?? '')),
        )));

        if ($hosts === []) {
            return ['ok' => false, 'message' => 'No directory host was provided.'];
        }

        $host = $hosts[0];
        $port = (int) ($values['port'] ?? 389);
        $mode = (string) ($values['security_mode'] ?? 'none');
        $baseDn = trim((string) ($values['base_dn'] ?? ''));
        $filter = trim((string) ($values['user_filter'] ?? '')) ?: '(objectClass=*)';
        $bindDn = (string) ($values['bind_dn'] ?? '');

        $connection = null;

        try {
            $caCert = storage_path('app/ldap/ca.crt');
            if (is_file($caCert)) {
                ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $caCert);
            }

            $url = ($mode === 'ldaps' ? 'ldaps' : 'ldap').'://'.$host.':'.$port;
            $connection = ldap_connect($url);
            if ($connection === false) {
                return ['ok' => false, 'message' => $this->sanitise('ldap_connect failed.', $bindPassword)];
            }

            ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, 5);
            ldap_set_option($connection, LDAP_OPT_TIMELIMIT, 5);
            ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);

            if ($mode === 'starttls' && ! ldap_start_tls($connection)) {
                return ['ok' => false, 'message' => $this->sanitise('STARTTLS failed: '.ldap_error($connection), $bindPassword)];
            }

            if (! ldap_bind($connection, $bindDn, $bindPassword)) {
                return ['ok' => false, 'message' => $this->sanitise('Bind failed: '.ldap_error($connection), $bindPassword)];
            }

            $search = ldap_search($connection, $baseDn, $filter, [], 0, 1);
            if ($search === false) {
                return ['ok' => false, 'message' => $this->sanitise('Base DN search failed: '.ldap_error($connection), $bindPassword)];
            }

            ldap_get_entries($connection, $search);

            return ['ok' => true, 'message' => 'Directory reachable, bind and base DN search OK.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $this->sanitise($e->getMessage(), $bindPassword)];
        } finally {
            if (is_resource($connection)) {
                ldap_unbind($connection);
            }
        }
    }

    private function sanitise(string $message, string $password): string
    {
        if ($password !== '') {
            $message = str_replace($password, '***', $message);
        }

        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        return mb_substr($message, 0, 300);
    }
}
