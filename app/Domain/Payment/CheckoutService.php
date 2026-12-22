<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use CareOfID\Support\Clock;
use DateInterval;
use PDO;
use Throwable;

final class CheckoutService
{
    /** @param array{price: string, app_url: string} $settings */
    public function __construct(private PDO $db, private CheckoutGateway $gateway, private Clock $clock, private array $settings)
    {
    }

    /** @return array{successful: bool, message: string, url: ?string, offer: ?string} */
    public function start(int $userId): array
    {
        $now = $this->clock->now();
        $this->db->beginTransaction();
        try {
            $account = $this->db->prepare("SELECT u.email_normalized,c.id coid_id FROM users u JOIN coids c ON c.user_id=u.id AND c.status='active' AND c.deleted_at IS NULL WHERE u.id=:user AND u.lifecycle_state='active' AND u.deleted_at IS NULL LIMIT 1");
            $account->execute(['user' => $userId]);
            $row = $account->fetch();
            if (!is_array($row)) { $this->db->rollBack(); return $this->failure('Create an active COID before upgrading.'); }
            $coidId = (int) $row['coid_id'];
            $paid = $this->db->prepare("SELECT id FROM entitlements WHERE user_id=:user AND plan='paid' AND status IN ('pending','active','past_due','disputed') LIMIT 1");
            $paid->execute(['user' => $userId]);
            if ($paid->fetchColumn() !== false) { $this->db->rollBack(); return $this->failure('This COID already has a paid service or unresolved payment.'); }

            $allocation=$this->db->prepare('SELECT id,status,stripe_checkout_session_id,reservation_expires_at FROM payment_promotion_allocations WHERE user_id=:user FOR UPDATE');$allocation->execute(['user'=>$userId]);$existing=$allocation->fetch();
            if(is_array($existing)&&$existing['status']==='checkout_created'&&is_string($existing['stripe_checkout_session_id'])){$allocationId=(int)$existing['id'];$sessionId=$existing['stripe_checkout_session_id'];$this->db->rollBack();$open=$this->gateway->findOpen($sessionId);if($open!==null)return ['successful'=>true,'message'=>'Checkout resumed.','url'=>$open['url'],'offer'=>'standard'];$state=$this->gateway->status($sessionId);if($state['status']==='complete'||$state['payment_status']==='paid')return $this->failure('Your completed Checkout is awaiting payment confirmation. Do not start another Checkout.');if($state['status']!=='expired')return $this->failure('Your previous Checkout is still being confirmed. Please wait and refresh this page.');$this->db->prepare("UPDATE payment_promotion_allocations SET status='released' WHERE id=:id AND status='checkout_created' AND stripe_checkout_session_id=:session")->execute(['id'=>$allocationId,'session'=>$sessionId]);return $this->start($userId);}
            if(is_array($existing)&&$existing['status']==='payment_sheet_created'){$this->db->rollBack();return $this->failure('A mobile payment is awaiting confirmation. Continue it in the app or wait for its status to update.');}
            $expires=$now->add(new DateInterval('PT30M'))->format('Y-m-d H:i:s.u');
            if(is_array($existing)){$allocationId=(int)$existing['id'];$this->db->prepare("UPDATE payment_promotion_allocations SET coid_id=:coid,offer='standard',counts_toward_founding=FALSE,status='reserved',stripe_checkout_session_id=NULL,reserved_at=:now,reservation_expires_at=:expires,activated_at=NULL WHERE id=:id")->execute(['coid'=>$coidId,'now'=>$now->format('Y-m-d H:i:s.u'),'expires'=>$expires,'id'=>$allocationId]);}
            else{$insert=$this->db->prepare("INSERT INTO payment_promotion_allocations(user_id,coid_id,offer,counts_toward_founding,status,reservation_expires_at) VALUES(:user,:coid,'standard',FALSE,'reserved',:expires)");$insert->execute(['user'=>$userId,'coid'=>$coidId,'expires'=>$expires]);$allocationId=(int)$this->db->lastInsertId();}
            $this->db->commit();

            $metadata=['careofid_user_id'=>(string)$userId,'careofid_coid_id'=>(string)$coidId,'careofid_allocation_id'=>(string)$allocationId,'careofid_offer'=>'standard'];
            $parameters=['mode'=>'subscription','line_items'=>[['price'=>$this->settings['price'],'quantity'=>1]],'customer_email'=>(string)$row['email_normalized'],'client_reference_id'=>(string)$userId,'payment_method_collection'=>'always','billing_address_collection'=>'required','automatic_tax'=>['enabled'=>true],'subscription_data'=>['metadata'=>$metadata],'metadata'=>$metadata,'success_url'=>rtrim($this->settings['app_url'],'/').'/shopping?checkout=success&session_id={CHECKOUT_SESSION_ID}','cancel_url'=>rtrim($this->settings['app_url'],'/').'/shopping?checkout=cancelled'];
            $idempotencyKey='careofid-standard-checkout-'.$allocationId.'-'.$now->format('Uu');
            try{$session=$this->gateway->create($parameters,$idempotencyKey);}catch(Throwable $e){$this->db->prepare("UPDATE payment_promotion_allocations SET status='released' WHERE id=:id AND status='reserved'")->execute(['id'=>$allocationId]);throw $e;}
            $this->db->prepare("UPDATE payment_promotion_allocations SET status='checkout_created',stripe_checkout_session_id=:session WHERE id=:id AND status='reserved'")->execute(['session'=>$session['id'],'id'=>$allocationId]);
            return ['successful'=>true,'message'=>'Checkout created.','url'=>$session['url'],'offer'=>'standard'];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log(sprintf(
                'Checkout start failed for user %d: %s: %s%s',
                $userId,
                $e::class,
                $e->getMessage(),
                method_exists($e, 'getJsonBody') ? ' Stripe details: '.json_encode($e->getJsonBody(), JSON_UNESCAPED_SLASHES) : ''
            ));
            return $this->failure('Secure Checkout could not be started. Please try again later.');
        }
    }

    /** @return array{successful: false, message: string, url: null, offer: null} */
    private function failure(string $message): array { return ['successful'=>false,'message'=>$message,'url'=>null,'offer'=>null]; }
}
