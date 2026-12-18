<?php

declare(strict_types=1);

namespace App\Notification\Sms\Provider;

use App\Notification\Sms\SmsSenderInterface;
use App\Notification\Sms\SmsSendResult;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

final class FakeSmsSender implements SmsSenderInterface
{
    private array $messages = [];

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function send(string $phoneNumber, string $content): SmsSendResult
    {
        $result = $this->callApi();

        $data = [
            'phoneNumber' => $phoneNumber,
            'content' => $content,
        ];

        if ($result->success) {
            $data['providerMessageId'] = $result->providerMessageId;
        } else {
            $data['errorMessage'] = $result->errorMessage;
        }

        $this->messages[] = $data;

        $this->logger->alert(sprintf('Fake SMS %s', $result->success ? 'sent' : 'error'), $data);

        return $result;
    }

    public function all(): array
    {
        return $this->messages;
    }

    public function count(): int
    {
        return count($this->messages);
    }

    public function clear(): void
    {
        $this->messages = [];
    }

    private function callApi(): SmsSendResult
    {
        try {
            $providerMessageId = 0 == random_int(1, 12) % 2 ? sprintf('fake-sms-uuid-%s', Uuid::v7()->toRfc4122()) : null;
        } catch (\Throwable $exception) {
            $providerMessageId = null;
            $this->logger->alert(sprintf('Fake SMS random error: %s', $exception->getMessage()), $exception->getTrace());
        }

        return null !== $providerMessageId ? SmsSendResult::success($providerMessageId) : SmsSendResult::failure(sprintf('SMS provider errorId: %s', uniqid()));
    }
}
