<?php
declare(strict_types=1);
namespace CareOfID\Infrastructure\Payment;
use CareOfID\Domain\Payment\RefundContext;
use Stripe\StripeClient;
use Throwable;
final class StripeRefundContext implements RefundContext
{
 private StripeClient $stripe;
 public function __construct(string $secretKey){$this->stripe=new StripeClient($secretKey);}
 public function lookup(string $subscriptionId):array
 {
  if(!preg_match('/^sub_[A-Za-z0-9]+$/',$subscriptionId))return ['error'=>'A valid Stripe subscription ID is unavailable.'];
  try{$subscription=$this->stripe->subscriptions->retrieve($subscriptionId,['expand'=>['latest_invoice']]);$invoice=$subscription->latest_invoice??null;if(is_string($invoice)&&$invoice!=='')$invoice=$this->stripe->invoices->retrieve($invoice,['expand'=>['payment_intent','charge']]);if(!is_object($invoice))return ['error'=>'Stripe did not return a latest invoice for this subscription.'];$amount=is_numeric($invoice->amount_paid??null)?(int)$invoice->amount_paid:null;$currency=is_string($invoice->currency??null)?strtoupper($invoice->currency):null;$chargeId=$this->id($invoice->charge??null);$amountRefunded=0;if($chargeId!==null){$charge=$this->stripe->charges->retrieve($chargeId,[]);$amountRefunded=is_numeric($charge->amount_refunded??null)?(int)$charge->amount_refunded:0;}return ['subscription_id'=>$subscriptionId,'customer_id'=>$this->id($subscription->customer??null),'invoice_id'=>$this->id($invoice),'payment_intent_id'=>$this->id($invoice->payment_intent??null),'charge_id'=>$chargeId,'amount_paid'=>$amount,'amount_refunded'=>$amountRefunded,'currency'=>$currency,'paid_at'=>is_numeric($invoice->status_transitions->paid_at??null)?gmdate('Y-m-d H:i:s',(int)$invoice->status_transitions->paid_at):null,'invoice_status'=>is_string($invoice->status??null)?$invoice->status:null];}catch(Throwable $error){return ['error'=>'Stripe payment details could not be loaded: '.mb_substr($error->getMessage(),0,180)];}
 }
 public function verifyFullRefund(string $subscriptionId,string $refundId):array
 {
  try{$context=$this->lookup($subscriptionId);if(isset($context['error']))return $context;$refund=$this->stripe->refunds->retrieve($refundId,[]);$refundCharge=$this->id($refund->charge??null);if(($context['charge_id']??null)!==null&&$refundCharge!==$context['charge_id'])return ['error'=>'The Stripe refund does not belong to this subscription payment.'];if(($refund->status??'')!=='succeeded')return ['error'=>'The Stripe refund has not succeeded.'];if($context['amount_paid']===null||(int)$context['amount_refunded']<(int)$context['amount_paid'])return ['error'=>'Stripe does not show the original payment as fully refunded.'];return $context+['verified'=>true];}catch(Throwable $error){return ['error'=>'The Stripe refund could not be verified: '.mb_substr($error->getMessage(),0,180)];}
 }
 private function id(mixed $value):?string{if(is_string($value)&&$value!=='')return $value;if(is_object($value)&&isset($value->id)&&is_string($value->id))return $value->id;return null;}
}
