<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use CareOfID\Domain\Account\ActionResult;
use CareOfID\Infrastructure\Audit\AuditRepository;
use PDO;
use Throwable;

final class RefundReviewService
{
    public function __construct(private PDO $db,private AuditRepository $audit,private ?RefundContext $stripe=null) {}

    public function decide(int $adminId,int $requestId,string $decision,string $reason,string $externalRefundId,string $correlation,?string $ip,string $agent):ActionResult
    {
        $reason=trim($reason);$externalRefundId=trim($externalRefundId);
        if(!in_array($decision,['approved','rejected'],true))return ActionResult::failure('Choose approve or reject.');
        if(mb_strlen($reason)<10)return ActionResult::failure('Enter a decision reason of at least 10 characters.');
        if($decision==='approved'&&!preg_match('/^re_[A-Za-z0-9]+$/',$externalRefundId))return ActionResult::failure('Approve only after issuing the refund in Stripe, then enter its re_ refund ID.');
        if($decision==='rejected')$externalRefundId='';
        if($decision==='approved'&&$this->stripe!==null){$subscription=$this->db->prepare('SELECT e.stripe_subscription_id FROM payment_refund_requests r JOIN entitlements e ON e.id=r.entitlement_id WHERE r.id=:id AND r.status=\'pending\'');$subscription->execute(['id'=>$requestId]);$subscriptionId=$subscription->fetchColumn();if(!is_string($subscriptionId)||$subscriptionId==='')return ActionResult::failure('The refund request has no Stripe subscription to verify.');$verified=$this->stripe->verifyFullRefund($subscriptionId,$externalRefundId);if(isset($verified['error']))return ActionResult::failure((string)$verified['error']);}
        $this->db->beginTransaction();
        try{
            $find=$this->db->prepare("SELECT r.id,r.entitlement_id,r.user_id FROM payment_refund_requests r WHERE r.id=:id AND r.status='pending' FOR UPDATE");$find->execute(['id'=>$requestId]);$row=$find->fetch();
            if(!is_array($row)){$this->db->rollBack();return ActionResult::failure('That refund request is no longer pending.');}
            $update=$this->db->prepare("UPDATE payment_refund_requests SET status=:status,decided_at=CURRENT_TIMESTAMP(6),decided_by_admin_id=:admin,decision_reason=:reason,external_refund_id=:external WHERE id=:id");
            $update->execute(['status'=>$decision,'admin'=>$adminId,'reason'=>$reason,'external'=>$externalRefundId===''?null:$externalRefundId,'id'=>$requestId]);
            if($decision==='approved'){
                $this->db->prepare("UPDATE entitlements SET status='refunded',expires_at=CURRENT_TIMESTAMP(6),grace_ends_at=NULL,cancel_at_period_end=TRUE WHERE id=:id")->execute(['id'=>$row['entitlement_id']]);
            }
            $this->audit->adminEvent($adminId,'subscription.refund_'.$decision,'payment_refund_request',$requestId,$correlation,$ip,$agent,['reason'=>$reason,'external_refund_id'=>$externalRefundId===''?null:$externalRefundId,'user_id'=>(int)$row['user_id']]);
            $this->db->commit();return ActionResult::success($decision==='approved'?'Refund approval recorded and paid access ended.':'Refund request rejected.');
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
