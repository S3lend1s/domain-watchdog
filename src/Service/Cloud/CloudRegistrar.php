<?php

namespace App\Service\Cloud;

use App\Config\ConnectorProvider;
use App\Entity\Connector;
use App\Entity\Watchlist;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

#[Autoconfigure(public: true)]
final readonly class CloudRegistrar
{
    public function __construct(
        private AliyunDomainClient $aliyun,
        private TencentDomainClient $tencent,
        private Connection $db,
        private LoggerInterface $logger,
        private KernelInterface $kernel,
        private MailerInterface $mailer,
        private string $mailerSenderEmail,
        private string $mailerSenderName,
    ) {
    }

    private function client(Connector $connector): AliyunDomainClient|TencentDomainClient
    {
        return match ($connector->getProvider()) {
            ConnectorProvider::ALIYUN => $this->aliyun,
            ConnectorProvider::TENCENT => $this->tencent,
            default => throw new \LogicException('Unsupported cloud provider'),
        };
    }

    public function validate(Connector $connector): void
    {
        $data = $connector->getAuthData();
        $credentials = [];
        foreach (['accessKeyId', 'accessKeySecret', 'templateId'] as $key) {
            $value = $data[$key] ?? '';
            if (!is_string($value) || ('' === trim($value) && 'templateId' !== $key) || preg_match('/[\r\n]/', $value)) {
                throw new BadRequestHttpException('请检查云平台密钥和注册模板 ID。');
            }
            $credentials[$key] = trim($value);
        }
        if (ConnectorProvider::ALIYUN === $connector->getProvider() && '' !== $credentials['templateId'] && !preg_match('/^[1-9][0-9]*$/D', $credentials['templateId'])) {
            throw new BadRequestHttpException('阿里云注册模板 ID 应为正整数。');
        }
        try {
            $this->client($connector)->available($credentials['accessKeyId'], $credentials['accessKeySecret'], 'example.com');
        } catch (\RuntimeException) {
            throw new BadRequestHttpException('无法验证云平台连接，请检查密钥、域名查询权限和网络。');
        }
        $connector->setAuthData($credentials);
    }

    public function process(Watchlist $list): void
    {
        $connector = $list->getConnector();
        if (!$list->isEnabled() || !$connector || $connector->getUser() !== $list->getUser()) {
            return;
        }
        foreach ($list->getDomains() as $domain) {
            $name = $domain->getLdhName();
            try {
                $this->check($list, $connector, $name);
            } catch (\RuntimeException $error) {
                $this->logger->warning('Cloud domain check failed', [
                    'domain' => $name, 'provider' => $connector->getProvider()->value, 'type' => $error::class,
                ]);
            }
        }
    }

    private function check(Watchlist $list, Connector $connector, string $domain): void
    {
        $client = $this->client($connector);
        ['accessKeyId' => $id, 'accessKeySecret' => $secret] = $connector->getAuthData();
        $key = [$connector->getId(), $domain];
        $order = $this->db->fetchAssociative('SELECT status, task_id FROM cloud_registration WHERE connector_id = ? AND domain = ?', $key);
        if ($order && 'pending' === $order['status']) {
            $result = $client->registrationStatus($id, $secret, $domain, $order['task_id']);
            if (null !== $result && $this->db->executeStatement("UPDATE cloud_registration SET status = ? WHERE connector_id = ? AND domain = ? AND status = 'pending'", [$result ? 'success' : 'failed', ...$key])) {
                $this->notify($list, $domain, ($result ? '注册任务已成功执行，请在云平台核对域名归属' : '注册失败，请检查云平台订单').'，任务号 '.$order['task_id']);
            }
        }

        $available = $client->available($id, $secret, $domain);
        $changed = $this->db->executeStatement('INSERT INTO cloud_availability (watchlist_token, connector_id, domain, available)
            VALUES (?, ?, ?, ?) ON CONFLICT (watchlist_token, connector_id, domain) DO UPDATE SET available = EXCLUDED.available
            WHERE cloud_availability.available <> EXCLUDED.available', [$list->getToken(), ...$key, (int) $available]);
        if (!$available) {
            return;
        }
        if ($changed) {
            $this->notify($list, $domain, '云平台查询显示可以注册，请以实际下单结果为准。');
        }
    private function notify(Watchlist $list, string $domain, string $text): void
    {
        $provider = ConnectorProvider::ALIYUN === $list->getConnector()->getProvider() ? '阿里云' : '腾讯云';
        foreach ($list->getNotificationAddresses() ?: [$list->getUser()->getEmail()] as $address) {
            $this->mailer->send((new Email())
                ->from(new Address($this->mailerSenderEmail, $this->mailerSenderName))
                ->to($address)->subject($provider.'域名通知：'.$domain)
                ->text($list->getName()."\n".$domain."\n".$text));
        }
    }
}


