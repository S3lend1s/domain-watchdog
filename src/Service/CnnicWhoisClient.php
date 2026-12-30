<?php

namespace App\Service;

use App\Exception\DomainNotFoundException;
use App\Exception\RdapServerException;

class CnnicWhoisClient
{
    public function lookup(string $fqdn): array
    {
        $fqdn = strtolower($fqdn);
        if (!str_ends_with($fqdn, '.cn') || !filter_var($fqdn, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new RdapServerException('Invalid CNNIC domain');
        }

        $socket = @stream_socket_client('tcp://whois.cnnic.cn:43', $errno, $error, 5);
        if (false === $socket) {
            throw new RdapServerException('Cannot connect to CNNIC WHOIS');
        }
        try {
            stream_set_timeout($socket, 5);
            $query = $fqdn."\r\n";
            if (@fwrite($socket, $query) !== strlen($query)) {
                throw new RdapServerException('Cannot send CNNIC WHOIS query');
            }
            $reply = @stream_get_contents($socket, 65537);
            if (false === $reply || strlen($reply) > 65536 || stream_get_meta_data($socket)['timed_out'] || !feof($socket)) {
                throw new RdapServerException('Incomplete or oversized CNNIC WHOIS response');
            }
        } finally {
            fclose($socket);
        }

        return $this->parseResponse($fqdn, $reply);
    }

    public function parseResponse(string $fqdn, string $reply): array
    {
        if (preg_match('/^No matching record\.?$/iD', trim($reply))) {
            throw DomainNotFoundException::fromDomain($fqdn);
        }

        $fields = [];
        foreach (explode("\n", $reply) as $line) {
            $parts = explode(':', $line, 2);
            if (isset($parts[1]) && '' !== trim($parts[1])) {
                $fields[strtolower(trim($parts[0]))][] = trim($parts[1]);
            }
        }
        if ([$fqdn] !== array_map('strtolower', $fields['domain name'] ?? []) || empty($fields['domain status'])) {
            throw new RdapServerException('Unexpected CNNIC WHOIS response');
        }

        $data = ['ldhName' => $fqdn, 'nameservers' => []];
        foreach (['registration time' => 'registration', 'expiration time' => 'expiration'] as $field => $action) {
            $value = $fields[$field][0] ?? '';
            $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new \DateTimeZone('Asia/Shanghai'));
            if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
                throw new RdapServerException('Invalid CNNIC WHOIS '.$field);
            }
            $data['events'][] = ['eventAction' => $action, 'eventDate' => $date->format(DATE_ATOM)];
        }
        foreach ($fields['domain status'] as $status) {
            $code = strtok($status, " \t");
            $data['status'][] = 'ok' === $code ? 'active' : strtolower((string) preg_replace('/(?<=[a-z])([A-Z])/', ' $1', $code));
        }
        foreach ($fields['name server'] ?? [] as $server) {
            $data['nameservers'][] = ['ldhName' => strtolower(rtrim($server, '.'))];
        }
        if (isset($fields['roid'])) {
            $data['handle'] = $fields['roid'][0];
        }
        if (isset($fields['sponsoring registrar'])) {
            $data['entities'][] = [
                'roles' => ['registrar'],
                'vcardArray' => ['vcard', [['version', [], 'text', '4.0'], ['fn', [], 'text', $fields['sponsoring registrar'][0]]]],
            ];
        }
        $data['secureDNS']['delegationSigned'] = 'signedDelegation' === ($fields['dnssec'][0] ?? null);

        return $data;
    }
}
