<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use Forwext\Core\Domain\Entity\EntityId;

interface PaymentOrderRefundedListener
{
    public function onOrderRefunded(EntityId $orderId,DateTimeImmutable $at):void;
}
