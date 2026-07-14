<?php

namespace App\Services\DomainEvents;

use App\Contracts\AmqpPublisherClient;
use PhpAmqpLib\Connection\AMQPConnectionConfig;
use PhpAmqpLib\Connection\AMQPConnectionFactory;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use Throwable;

final class PhpAmqpLibPublisherClient implements AmqpPublisherClient
{
    public function publishConfirmed(
        string $exchange,
        string $routingKey,
        string $body,
        array $properties,
    ): void {
        $connection = null;
        $channel = null;

        try {
            $heartbeat = (int) config('rabbitmq.heartbeat', 0);
            $minimumIoTimeout = $heartbeat > 0 ? ($heartbeat * 2) + 1 : 0.1;
            $config = new AMQPConnectionConfig;
            $config->setHost((string) config('rabbitmq.host'));
            $config->setPort((int) config('rabbitmq.port'));
            $config->setUser((string) config('rabbitmq.user'));
            $config->setPassword((string) config('rabbitmq.password'));
            $config->setVhost((string) config('rabbitmq.vhost'));
            $config->setConnectionTimeout((float) config('rabbitmq.connection_timeout', 3.0));
            $config->setReadTimeout(max(
                $minimumIoTimeout,
                (float) config('rabbitmq.read_timeout', 5.0),
            ));
            $config->setWriteTimeout(max(
                $minimumIoTimeout,
                (float) config('rabbitmq.write_timeout', 5.0),
            ));
            $config->setChannelRPCTimeout((float) config('rabbitmq.confirm_timeout', 5.0));
            $config->setHeartbeat($heartbeat);
            $config->setKeepalive((bool) config('rabbitmq.keepalive', false));
            $config->setConnectionName((string) config('rabbitmq.connection_name', 'delo-hub-outbox'));

            if ((bool) config('rabbitmq.tls.enabled', false)) {
                $config->setIsSecure(true);
                $config->setSslVerify((bool) config('rabbitmq.tls.verify_peer', true));
                $config->setSslVerifyName((bool) config('rabbitmq.tls.verify_peer_name', true));
                $config->setSslCaCert($this->nullableConfig('rabbitmq.tls.ca_file'));
                $config->setSslCert($this->nullableConfig('rabbitmq.tls.certificate_file'));
                $config->setSslKey($this->nullableConfig('rabbitmq.tls.private_key_file'));
                $config->setSslPassPhrase($this->nullableConfig('rabbitmq.tls.private_key_passphrase'));
            }

            $connection = AMQPConnectionFactory::create($config);
            $channel = $connection->channel();
            $channel->exchange_declare($exchange, 'topic', false, true, false);
            $channel->confirm_select();
            $channel->set_nack_handler(static function (AMQPMessage $message): never {
                throw new RuntimeException('RabbitMQ rejected a published domain event.');
            });
            $channel->basic_publish(
                new AMQPMessage($body, $properties),
                $exchange,
                $routingKey,
                false,
            );
            $channel->wait_for_pending_acks((float) config('rabbitmq.confirm_timeout', 5.0));
        } finally {
            try {
                $channel?->close();
            } catch (Throwable) {
                // Preserve the publish/confirm result rather than masking it with close errors.
            }

            try {
                $connection?->close();
            } catch (Throwable) {
                // Preserve the publish/confirm result rather than masking it with close errors.
            }
        }
    }

    private function nullableConfig(string $key): ?string
    {
        $value = trim((string) config($key, ''));

        return $value === '' ? null : $value;
    }
}
