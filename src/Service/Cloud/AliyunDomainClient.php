<?php

namespace App\Service\Cloud;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class AliyunDomainClient
{
    private const HOST = 'domain.aliyuncs.com';

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    public function available(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain): bool
    {
        $data = $this->request($id, $secret, 'CheckDomain', ['DomainName' => $domain]);

        if (!is_string($data['DomainName'] ?? null) || 0 !== strcasecmp($domain, $data['DomainName'])) {
            throw new \RuntimeException('Invalid Aliyun CheckDomain response.');
        }

        return match ($data['Avail'] ?? null) {
            '1', 1 => true,
            '0', 0, '3', 3, '4', 4, '-2', -2, '-3', -3 => false,
            default => throw new \RuntimeException('Aliyun could not determine domain availability.'),
        };
    }

    public function register(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain, string $templateId): string
    {
        if (!preg_match('/^[1-9][0-9]*$/D', $templateId)) {
            throw new \InvalidArgumentException('Invalid Aliyun registrant profile ID.');
        }
        $data = $this->request($id, $secret, 'SaveSingleTaskForCreatingOrderActivate', [
            'DomainName' => $domain,
            'PermitPremiumActivation' => 'false',
            'RegistrantProfileId' => $templateId,
            'SubscriptionDuration' => 1,
            'TrademarkDomainActivation' => 'false',
        ], 'POST');
        if (!is_string($data['TaskNo'] ?? null) || '' === trim($data['TaskNo'])) {
            throw new \RuntimeException('Missing Aliyun registration task number.');
        }

        return $data['TaskNo'];
    }

    public function registrationStatus(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain, string $taskNo): ?bool
    {
        $data = $this->request($id, $secret, 'QueryTaskDetailList', [
            'DomainName' => $domain,
            'PageNum' => 1,
            'PageSize' => 1,
            'TaskNo' => $taskNo,
        ]);
        $task = $data['Data']['TaskDetail'][0] ?? null;
        if (($task['TaskNo'] ?? null) !== $taskNo || 'ORDER_ACTIVATE' !== ($task['TaskType'] ?? null)
            || !is_string($task['DomainName'] ?? null) || 0 !== strcasecmp($domain, $task['DomainName'])) {
            throw new \RuntimeException('Invalid Aliyun registration task.');
        }

        return match ($task['TaskStatusCode'] ?? null) {
            0, 1 => null,
            2 => true,
            3 => false,
            default => throw new \RuntimeException('Unknown Aliyun registration task status.'),
        };
    }

    private function request(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $action, array $params, string $method = 'GET'): array
    {
        ksort($params);
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $payloadHash = hash('sha256', '');
        $headers = [
            'host' => self::HOST,
            'x-acs-action' => $action,
            'x-acs-content-sha256' => $payloadHash,
            'x-acs-date' => gmdate('Y-m-d\TH:i:s\Z'),
            'x-acs-signature-nonce' => bin2hex(random_bytes(16)),
            'x-acs-version' => '2018-01-29',
        ];
        ksort($headers);
        $signed = implode(';', array_keys($headers));
        $canonical = "$method\n/\n$query\n";
        foreach ($headers as $name => $value) {
            $canonical .= "$name:$value\n";
        }
        $canonical .= "\n$signed\n$payloadHash";
        $signature = hash_hmac('sha256', "ACS3-HMAC-SHA256\n".hash('sha256', $canonical), $secret);
        $headers['Authorization'] = "ACS3-HMAC-SHA256 Credential=$id,SignedHeaders=$signed,Signature=$signature";
        $headers['Accept'] = 'application/json';

        try {
            $data = $this->httpClient->request($method, 'https://'.self::HOST.'/?'.$query, [
                'headers' => $headers,
                'max_redirects' => 0,
                'max_duration' => 10,
            ])->toArray();
        } catch (ExceptionInterface|\InvalidArgumentException) {
            throw new \RuntimeException("Aliyun $action request failed.");
        }

        if (isset($data['Code'])) {
            throw new \RuntimeException("Aliyun $action request failed.");
        }

        return $data;
    }
}
