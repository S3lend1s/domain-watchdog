<?php

namespace App\Tests\Service\Cloud;

use App\Service\Cloud\TencentDomainClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class TencentDomainClientTest extends TestCase
{
    public function testAvailability(): void
    {
        foreach ([true, false] as $available) {
            $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($available): MockResponse {
                self::assertSame('POST', $method);
                self::assertSame('https://domain.tencentcloudapi.com/', $url);
                self::assertSame('{"DomainName":"example.com","Period":"1"}', $options['body']);
                self::assertContains('X-TC-Action: CheckDomain', $options['headers']);
                self::assertContains('X-TC-Version: 2018-08-08', $options['headers']);
                self::assertMatchesRegularExpression('#^Authorization: TC3-HMAC-SHA256 Credential=id/\d{4}-\d{2}-\d{2}/domain/tc3_request, SignedHeaders=content-type;host;x-tc-action, Signature=[a-f0-9]{64}$#', $options['normalized_headers']['authorization'][0]);

                return new MockResponse(json_encode(['Response' => ['DomainName' => 'example.com', 'Available' => $available]], JSON_THROW_ON_ERROR));
            });
            self::assertSame($available, (new TencentDomainClient($http))->available('id', 'secret', 'example.com'));
        }
    }

    public function testRegistration(): void
    {
        $http = new MockHttpClient([
            new MockResponse('{"Response":{"DomainName":"example.com","Available":true,"Premium":false}}'),
            static function (string $method, string $url, array $options): MockResponse {
                self::assertContains('X-TC-Action: CreateDomainBatch', $options['headers']);
                self::assertSame('{"TemplateId":"tmpl-1","Period":1,"Domains":["example.com"],"PayMode":1,"AutoRenewFlag":0}', $options['body']);

                return new MockResponse('{"Response":{"LogId":318}}');
            },
        ]);
        self::assertSame('318', (new TencentDomainClient($http))->register('id', 'secret', 'example.com', 'tmpl-1'));
    }

    public function testPremiumDomainIsNeverOrdered(): void
    {
        $http = new MockHttpClient(new MockResponse('{"Response":{"DomainName":"example.com","Available":true,"Premium":true}}'));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('available standard domain');
        (new TencentDomainClient($http))->register('id', 'secret', 'example.com', 'tmpl-1');
    }

    public function testRegistrationStatus(): void
    {
        foreach (['success' => true, 'failed' => false, 'doing' => null] as $status => $expected) {
            $detail = ['Action' => 'new', 'Domain' => 'example.com', 'Status' => $status];
            $http = new MockHttpClient(new MockResponse(json_encode(['Response' => ['DomainBatchDetailSet' => [$detail]]], JSON_THROW_ON_ERROR)));
            self::assertSame($expected, (new TencentDomainClient($http))->registrationStatus('id', 'secret', 'example.com', '318'));
        }
    }

    public static function invalidResponses(): iterable
    {
        yield ['{"Response":{"DomainName":"example.com","Available":"false"}}', 200];
        yield ['{"Response":{"DomainName":"other.com","Available":true}}', 200];
        yield ['{"Response":{"Error":{"Message":"secret"},"DomainName":"example.com","Available":true}}', 200];
        yield ['{}', 200];
        yield ['secret', 200];
        yield ['secret', 503];
    }

    #[DataProvider('invalidResponses')]
    public function testUncertainResultsThrow(string $body, int $status): void
    {
        $http = new MockHttpClient(new MockResponse($body, ['http_code' => $status]));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/^Tencent Cloud CheckDomain (request failed|returned no reliable availability)\.$/');
        (new TencentDomainClient($http))->available('id', 'secret', 'example.com');
    }
}
