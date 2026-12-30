<?php

namespace App\Service\Cloud;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class TencentDomainClient
{
    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    public function available(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain): bool
    {
        return $this->check($id, $secret, $domain)['Available'];
    }

    public function register(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain, string $templateId): string
    {
        $check = $this->check($id, $secret, $domain);
        if (!$check['Available'] || false !== ($check['Premium'] ?? null) || '' === trim($templateId)) {
            throw new \RuntimeException('Tencent Cloud registration requires an available standard domain and a template.');
        }

        $response = $this->request($id, $secret, 'CreateDomainBatch', [
            'TemplateId' => $templateId,
            'Period' => 1,
            'Domains' => [$domain],
            'PayMode' => 1,
            'AutoRenewFlag' => 0,
        ]);
        if (!is_int($response['LogId'] ?? null) || $response['LogId'] < 1) {
            throw new \RuntimeException('Tencent Cloud registration returned no valid log ID.');
        }

        return (string) $response['LogId'];
    }

    public function registrationStatus(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain, string $taskId): ?bool
    {
        if ((int) $taskId < 1 || (string) (int) $taskId !== $taskId) {
            throw new \InvalidArgumentException('Invalid Tencent Cloud log ID.');
        }
        $response = $this->request($id, $secret, 'DescribeBatchOperationLogDetails', ['LogId' => (int) $taskId]);
        $detail = $response['DomainBatchDetailSet'][0] ?? null;
        if ('new' !== ($detail['Action'] ?? null) || !is_string($detail['Domain'] ?? null) || 0 !== strcasecmp($domain, $detail['Domain'])) {
            throw new \RuntimeException('Tencent Cloud registration log does not match the domain.');
        }

        return match ($detail['Status'] ?? null) {
            'success' => true,
            'failed' => false,
            'doing' => null,
            default => throw new \RuntimeException('Unknown Tencent Cloud registration status.'),
        };
    }

    private function check(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $domain): array
    {
        $response = $this->request($id, $secret, 'CheckDomain', ['DomainName' => $domain, 'Period' => '1']);
        if (!is_bool($response['Available'] ?? null) || !is_string($response['DomainName'] ?? null) || 0 !== strcasecmp($response['DomainName'], $domain)) {
            throw new \RuntimeException('Tencent Cloud CheckDomain returned no reliable availability.');
        }

        return $response;
    }

    private function request(#[\SensitiveParameter] string $id, #[\SensitiveParameter] string $secret, string $action, array $parameters): array
    {
        $timestamp = time();
        $date = gmdate('Y-m-d', $timestamp);
        $scope = "$date/domain/tc3_request";
        $host = 'domain.tencentcloudapi.com';
        $type = 'application/json; charset=utf-8';
        $body = json_encode($parameters, JSON_THROW_ON_ERROR);
        $lowerAction = strtolower($action);
        $signedHeaders = 'content-type;host;x-tc-action';
        $canonical = "POST\n/\n\ncontent-type:$type\nhost:$host\nx-tc-action:$lowerAction\n\n$signedHeaders\n".hash('sha256', $body);
        $toSign = "TC3-HMAC-SHA256\n$timestamp\n$scope\n".hash('sha256', $canonical);
        $dateKey = hash_hmac('sha256', $date, 'TC3'.$secret, true);
        $serviceKey = hash_hmac('sha256', 'domain', $dateKey, true);
        $signingKey = hash_hmac('sha256', 'tc3_request', $serviceKey, true);
        $signature = hash_hmac('sha256', $toSign, $signingKey);

        try {
            $response = $this->httpClient->request('POST', "https://$host/", [
                'headers' => [
                    'Content-Type' => $type,
                    'X-TC-Action' => $action,
                    'X-TC-Version' => '2018-08-08',
                    'X-TC-Timestamp' => (string) $timestamp,
                    'Authorization' => "TC3-HMAC-SHA256 Credential=$id/$scope, SignedHeaders=$signedHeaders, Signature=$signature",
                ],
                'body' => $body,
                'max_redirects' => 0,
                'max_duration' => 10,
            ])->toArray()['Response'] ?? null;
        } catch (ExceptionInterface) {
            throw new \RuntimeException("Tencent Cloud $action request failed.");
        }

        if (!is_array($response) || isset($response['Error'])) {
            throw new \RuntimeException("Tencent Cloud $action request failed.");
        }

        return $response;
    }
}
