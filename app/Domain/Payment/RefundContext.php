<?php
declare(strict_types=1);
namespace CareOfID\Domain\Payment;
interface RefundContext
{
 public function lookup(string $subscriptionId):array;
 public function verifyFullRefund(string $subscriptionId,string $refundId):array;
}
