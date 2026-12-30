<?php

namespace App\Service;

use App\Entity\Domain;
use App\Repository\DomainEntityRepository;
use App\Repository\DomainEventRepository;

final readonly class DomainSnapshot
{
    public function __construct(
        private DomainEventRepository $events,
        private DomainEntityRepository $entities,
    ) {
    }

    /** @return array<string, string> */
    public function capture(Domain $domain): array
    {
        if ($domain->getDeleted()) {
            return ['注册状态' => '无注册记录'];
        }

        $fields = [
            '注册状态' => ['已注册'],
            '注册编号' => [$domain->getHandle()],
            '域名状态' => $domain->getStatus(),
            'DNSSEC' => [$domain->isDelegationSigned() ? '已签名' : '未签名'],
        ];
        foreach ($domain->getNameservers() as $server) {
            $fields['域名服务器'][] = strtolower($server->getLdhName());
        }
        // RDAP updates use bulk soft deletes. Read only current rows on both sides of the update.
        foreach ($this->events->findBy(['domain' => $domain, 'deleted' => false]) as $event) {
            $fields['事件 '.$event->getAction()][] = gmdate('Y-m-d H:i:s', $event->getDate()->getTimestamp()).' UTC';
        }
        foreach ($this->entities->findBy(['domain' => $domain, 'deletedAt' => null]) as $link) {
            if (in_array('registrar', $link->getRoles(), true)) {
                $entity = $link->getEntity();
                $name = $entity->getHandle();
                foreach ($entity->getJCard()[1] ?? [] as $property) {
                    if ('fn' === $property[0] && is_string($property[3] ?? null)) {
                        $name = $property[3];
                        break;
                    }
                }
                $fields['注册商'][] = $name;
            }
        }

        return array_map(static function (array $values): string {
            sort($values, SORT_STRING);

            return implode(', ', $values);
        }, $fields);
    }

    public function changes(array $before, Domain $domain): array
    {
        $after = $this->capture($domain);
        $changes = [];
        foreach (array_keys($before + $after) as $key) {
            $old = $before[$key] ?? '—';
            $new = $after[$key] ?? '—';
            if ($old !== $new) {
                $changes[] = $key.'：'.$old.' → '.$new;
            }
        }

        return $changes;
    }
}
