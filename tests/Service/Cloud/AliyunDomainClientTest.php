<?php

namespace App\Tests\Service\Cloud;

use App\Service\Cloud\AliyunDomainClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AliyunDomainClientTest extends TestCase
{
    public function testSignedLookup(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame('https://domain.aliyuncs.com/?DomainName=example.org', $url);
            $headers = $options['normalized_headers'];
            $names = 'host;x-acs-action;x-acs-content-sha256;x-acs-date;x-acs-signature-nonce;x-acs-version';
            $hash = hash('sha256', '');
            $date = explode(': ', $headers['x-acs-date'][0], 2)[1];
            $nonce = explode(': ', $headers['x-acs-signature-nonce'][0], 2)[1];
            $request = "GET\n/\nDomainName=example.org\nhost:domain.aliyuncs.com\nx-acs-action:CheckDomain\nx-acs-content-sha256:$hash\nx-acs-date:$date\nx-acs-signature-nonce:$nonce\nx-acs-version:2018-01-29\n\n$names\n$hash";
            $signature = hash_hmac('sha256', "ACS3-HMAC-SHA256\n".hash('sha256', $request), 'test-secret');
            self::assertSame("Authorization: ACS3-HMAC-SHA256 Credential=test-id,SignedHeaders=$names,Signature=$signature", $headers['authorization'][0]);

            return new MockResponse('{"DomainName":"example.org","Avail":"1"}');
        });
        self::assertTrue((new AliyunDomainClient($http))->available('test-id', 'test-secret', 'example.org'));
    }

    public static function responses(): iterable
    {
        foreach (['0', '3', '4', '-2', '-3'] as $status) {
            yield [['DomainName' => 'example.org', 'Avail' => $status], 200, false];
        }
        foreach (['-1', '9', null, true] as $status) {
            yield [['DomainName' => 'example.org', 'Avail' => $status], 200, null];
        }
        yield [['DomainName' => 'other.org', 'Avail' => '1'], 200, null];
        yield [['Message' => 'test-secret'], 403, null];
    }

    #[DataProvider('responses')]
    public function testResponses(array $data, int $code, ?bool $expected): void
    {
        $http = new MockHttpClient(new MockResponse(json_encode($data, JSON_THROW_ON_ERROR), ['http_code' => $code]));
        if (null === $expected) {
            $this->expectException(\RuntimeException::class);
            if (403 === $code) {
                $this->expectExceptionMessage('Aliyun CheckDomain request failed.');
            }
        }
        self::assertSame($expected, (new AliyunDomainClient($http))->available('test-id', 'test-secret', 'example.org'));
    }

    public function testRegistration(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://domain.aliyuncs.com/?DomainName=example.org&PermitPremiumActivation=false&RegistrantProfileId=123&SubscriptionDuration=1&TrademarkDomainActivation=false', $url);

            return new MockResponse('{"TaskNo":"abc"}');
        });
        self::assertSame('abc', (new AliyunDomainClient($http))->register('id', 'secret', 'example.org', '123'));
    }

    public function testRegistrationStatus(): void
    {
        foreach ([null, null, true, false] as $code => $expected) {
            $detail = ['TaskType' => 'ORDER_ACTIVATE', 'TaskNo' => 'abc', 'DomainName' => 'example.org', 'TaskStatusCode' => $code];
            $http = new MockHttpClient(new MockResponse(json_encode(['Data' => ['TaskDetail' => [$detail]]], JSON_THROW_ON_ERROR)));
            self::assertSame($expected, (new AliyunDomainClient($http))->registrationStatus('id', 'secret', 'example.org', 'abc'));
        }
    }
}
