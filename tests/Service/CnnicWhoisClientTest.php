<?php

namespace App\Tests\Service;

use App\Exception\DomainNotFoundException;
use App\Exception\RdapServerException;
use App\Service\CnnicWhoisClient;
use PHPUnit\Framework\TestCase;

class CnnicWhoisClientTest extends TestCase
{
    private const RECORD = <<<'WHOIS'
        Domain Name: EXAMPLE.CN
        ROID: test-cn
        Domain Status: clientTransferProhibited https://example.cn
        Domain Status: serverHold
        Sponsoring Registrar: 测试注册商
        Registration Time: 2020-03-01 03:04:05
        Expiration Time: 2030-03-01 03:04:05
        Name Server: NS1.EXAMPLE.CN.
        Name Server: ns2.example.cn
        DNSSEC: unsigned
        WHOIS;

    public function testRegistration(): void
    {
        $data = (new CnnicWhoisClient())->parseResponse('example.cn', self::RECORD);
        self::assertSame('test-cn', $data['handle']);
        self::assertSame(['client transfer prohibited', 'server hold'], $data['status']);
        self::assertSame(['registration', 'expiration'], array_column($data['events'], 'eventAction'));
        self::assertSame('2030-03-01T03:04:05+08:00', $data['events'][1]['eventDate']);
        self::assertSame(['ns1.example.cn', 'ns2.example.cn'], array_column($data['nameservers'], 'ldhName'));
        self::assertSame('测试注册商', $data['entities'][0]['vcardArray'][1][1][3]);
        self::assertFalse($data['secureDNS']['delegationSigned']);
    }

    public function testMissingDomain(): void
    {
        $this->expectException(DomainNotFoundException::class);
        (new CnnicWhoisClient())->parseResponse('example.cn', "No matching record.\r\n");
    }

    public function testUnexpectedResponses(): void
    {
        foreach (['', 'Query limit exceeded', "No matching record.\nError", str_replace('EXAMPLE.CN', 'OTHER.CN', self::RECORD), str_replace('2030-03', '2030-13', self::RECORD)] as $reply) {
            try {
                (new CnnicWhoisClient())->parseResponse('example.cn', $reply);
                self::fail('Unexpected WHOIS response accepted');
            } catch (RdapServerException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }
}
