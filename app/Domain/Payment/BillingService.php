<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use CareOfID\Domain\Account\ActionResult;
use CareOfID\Infrastructure\Audit\AuditRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

final class BillingService
{
    public function __construct(private PDO $db, private SubscriptionGateway $gateway, private AuditRepository $audit) {}

    public function cancelRenewal(int $userId, string $correlation, ?string $ip, string $agent): ActionResult
    {
        $find=$this->db->prepare("SELECT id,stripe_subscription_id,cancel_at_period_end FROM entitlements WHERE user_id=:user AND plan='paid' AND status IN ('active','past_due') LIMIT 1");$find->execute(['user'=>$userId]);$row=$find->fetch();
        if(!is_array($row)||!is_string($row['stripe_subscription_id'])||$row['stripe_subscription_id']==='')return ActionResult::failure('No cancellable CareOfID Plus subscription was found.');
        if((bool)$row['cancel_at_period_end'])return ActionResult::success('Automatic renewal is already cancelled. Paid access remains available through the current term.');
        try{$stripe=$this->gateway->cancelAtPeriodEnd($row['stripe_subscription_id']);$expires=$stripe['current_period_end']===null?null:(new DateTimeImmutable('@'.$stripe['current_period_end']))->format('Y-m-d H:i:s.u');$update=$this->db->prepare('UPDATE entitlements SET cancel_at_period_end=TRUE,cancelled_at=CURRENT_TIMESTAMP(6),expires_at=COALESCE(:expires,expires_at) WHERE id=:id');$update->execute(['expires'=>$expires,'id'=>$row['id']]);$this->audit->userEvent($userId,'subscription.renewal_cancelled','entitlement',(int)$row['id'],$correlation,$ip,$agent,['expires_at'=>$expires]);return ActionResult::success('Automatic renewal is cancelled. Paid access remains available through the current term.');}catch(Throwable $error){error_log($error::class.': '.$error->getMessage());return ActionResult::failure('Renewal could not be cancelled right now. Please try again later or contact support.');}
    }

    public function resumeRenewal(int $userId, string $correlation, ?string $ip, string $agent): ActionResult
    {
        $find=$this->db->prepare("SELECT id,stripe_subscription_id,cancel_at_period_end FROM entitlements WHERE user_id=:user AND plan='paid' AND status='active' LIMIT 1");$find->execute(['user'=>$userId]);$row=$find->fetch();
        if(!is_array($row)||!is_string($row['stripe_subscription_id'])||$row['stripe_subscription_id']==='')return ActionResult::failure('No renewable CareOfID Plus subscription was found.');
        if(!(bool)$row['cancel_at_period_end'])return ActionResult::success('Automatic renewal is already active.');
        try{$stripe=$this->gateway->resumeRenewal($row['stripe_subscription_id']);$expires=$stripe['current_period_end']===null?null:(new DateTimeImmutable('@'.$stripe['current_period_end']))->format('Y-m-d H:i:s.u');$update=$this->db->prepare('UPDATE entitlements SET cancel_at_period_end=FALSE,cancelled_at=NULL,expires_at=COALESCE(:expires,expires_at) WHERE id=:id');$update->execute(['expires'=>$expires,'id'=>$row['id']]);$this->audit->userEvent($userId,'subscription.renewal_resumed','entitlement',(int)$row['id'],$correlation,$ip,$agent,['expires_at'=>$expires]);return ActionResult::success('Automatic renewal has been resumed.');}catch(Throwable $error){error_log($error::class.': '.$error->getMessage());return ActionResult::failure('Renewal could not be resumed right now. Please try again later or contact support.');}
    }

    public function requestRefund(int $userId,string $reason,string $correlation,?string $ip,string $agent):ActionResult
    {
        $reason=trim($reason);if(mb_strlen($reason)<10)return ActionResult::failure('Please briefly explain the refund request.');
        $find=$this->db->prepare("SELECT id,initial_paid_at,effective_at FROM entitlements WHERE user_id=:user AND plan='paid' AND status IN ('active','past_due','cancelled') LIMIT 1");$find->execute(['user'=>$userId]);$row=$find->fetch();if(!is_array($row))return ActionResult::failure('No eligible paid entitlement was found.');
        $start=new DateTimeImmutable((string)($row['initial_paid_at']??$row['effective_at']));if($start<new DateTimeImmutable('-15 days'))return ActionResult::failure('The 15-day initial-payment refund request window has ended. You may still cancel renewal.');
        try{$insert=$this->db->prepare("INSERT INTO payment_refund_requests(user_id,entitlement_id,reason) VALUES(:user,:entitlement,:reason)");$insert->execute(['user'=>$userId,'entitlement'=>$row['id'],'reason'=>$reason]);$id=(int)$this->db->lastInsertId();$this->audit->userEvent($userId,'subscription.refund_requested','payment_refund_request',$id,$correlation,$ip,$agent,[]);return ActionResult::success('Your refund request was recorded for review.');}catch(Throwable){return ActionResult::failure('A refund request is already open or could not be recorded.');}
    }
}
