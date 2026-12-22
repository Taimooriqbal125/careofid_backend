<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use PDO;
use Stripe\StripeClient;
use Throwable;

final class StripeEventWorker
{
    private StripeClient $stripe;

    public function __construct(private PDO $db, string $secretKey)
    {
        $this->stripe = new StripeClient($secretKey);
    }

    /** @return array{processed:int,ignored:int,failed:int} */
    public function run(int $limit = 20): array
    {
        $result = ['processed' => 0, 'ignored' => 0, 'failed' => 0];
        $select = $this->db->prepare("SELECT id,external_event_id FROM payment_events WHERE status IN ('received','retry') ORDER BY id LIMIT :limit");
        $select->bindValue('limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $select->execute();

        foreach ($select->fetchAll() as $queued) {
            $id = (int) $queued['id'];
            try {
                $claim = $this->db->prepare("UPDATE payment_events SET status='processing',attempt_count=attempt_count+1,error_code=NULL,error_summary=NULL WHERE id=:id AND status IN ('received','retry')");
                $claim->execute(['id' => $id]);
                if ($claim->rowCount() !== 1) continue;

                $event = $this->stripe->events->retrieve((string) $queued['external_event_id'], []);
                $type=(string)$event->type;$object=$event->data->object;
                if($type==='checkout.session.completed'){$handled=$this->completedCheckout($id,$event,$object);$result[$handled?'processed':'ignored']++;continue;}
                if(in_array($type,['invoice.paid','invoice.payment_failed','customer.subscription.updated','customer.subscription.deleted','charge.refunded'],true)){$handled=$this->subscriptionEvent($id,$event,$object,$type);$result[$handled?'processed':'ignored']++;continue;}
                $this->finish($id, 'ignored');$result['ignored']++;continue;
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                $failed = $this->db->prepare("UPDATE payment_events SET status=IF(attempt_count<5,'retry','failed'),error_code=:code,error_summary=:summary WHERE id=:id AND status='processing'");
                $failed->execute(['code' => substr($error::class, 0, 100), 'summary' => substr($error->getMessage(), 0, 500), 'id' => $id]);
                $result['failed']++;
            }
        }
        return $result;
    }

    private function completedCheckout(int $id,object $event,object $session):bool
    {
                $metadata = $session->metadata ?? null;
                $userId = is_object($metadata) ? (int) ($metadata->careofid_user_id ?? 0) : 0;
                $coidId = is_object($metadata) ? (int) ($metadata->careofid_coid_id ?? 0) : 0;
                $allocationId = is_object($metadata) ? (int) ($metadata->careofid_allocation_id ?? 0) : 0;
                $sessionId = (string) ($session->id ?? '');
                $customerId = (string) ($session->customer ?? '');
                $subscriptionId = (string) ($session->subscription ?? '');
                if ($userId === 0 && $coidId === 0 && $allocationId === 0) {
                    $this->finish($id, 'ignored');
                    return false;
                }
                if ($userId < 1 || $coidId < 1 || $allocationId < 1 || $sessionId === '' || $customerId === '' || $subscriptionId === '' || (string) ($session->payment_status ?? '') !== 'paid') {
                    throw new \RuntimeException('Completed Checkout event lacks verified CareOfID payment metadata.');
                }

                $this->db->beginTransaction();
                $allocation = $this->db->prepare('SELECT id FROM payment_promotion_allocations WHERE id=:id AND user_id=:user AND coid_id=:coid AND stripe_checkout_session_id=:session FOR UPDATE');
                $allocation->execute(['id' => $allocationId, 'user' => $userId, 'coid' => $coidId, 'session' => $sessionId]);
                if ($allocation->fetchColumn() === false) throw new \RuntimeException('Checkout allocation does not match the signed Stripe event.');

                $entitlement = $this->db->prepare(<<<'SQL'
INSERT INTO entitlements(user_id,plan,status,stripe_customer_id,stripe_subscription_id,effective_at,initial_paid_at,last_external_event_id)
VALUES(:user,'paid','active',:customer,:subscription,CURRENT_TIMESTAMP(6),CURRENT_TIMESTAMP(6),:event)
ON DUPLICATE KEY UPDATE plan='paid',status='active',stripe_customer_id=VALUES(stripe_customer_id),stripe_subscription_id=VALUES(stripe_subscription_id),effective_at=CURRENT_TIMESTAMP(6),initial_paid_at=COALESCE(initial_paid_at,CURRENT_TIMESTAMP(6)),expires_at=NULL,grace_ends_at=NULL,last_external_event_id=VALUES(last_external_event_id)
SQL);
                $entitlement->execute(['user' => $userId, 'customer' => $customerId, 'subscription' => $subscriptionId, 'event' => (string) $event->id]);
                $activate = $this->db->prepare("UPDATE payment_promotion_allocations SET status='activated',activated_at=COALESCE(activated_at,CURRENT_TIMESTAMP(6)) WHERE id=:id");
                $activate->execute(['id' => $allocationId]);
                $complete = $this->db->prepare("UPDATE payment_events SET status='processed',processed_at=CURRENT_TIMESTAMP(6) WHERE id=:id AND status='processing'");
                $complete->execute(['id' => $id]);
                $this->db->commit();
                return true;
    }

    private function subscriptionEvent(int $id,object $event,object $object,string $type):bool
    {
        $subscription=$type==='customer.subscription.updated'||$type==='customer.subscription.deleted'?(string)($object->id??''):(string)($object->subscription??($object->parent->subscription_details->subscription??''));$customer=(string)($object->customer??'');
        $where=$subscription!==''?'stripe_subscription_id=:external':($customer!==''?'stripe_customer_id=:external':'');if($where===''){$this->finish($id,'ignored');return false;}
        $find=$this->db->prepare("SELECT id FROM entitlements WHERE {$where} LIMIT 1");$find->execute(['external'=>$subscription!==''?$subscription:$customer]);$entitlement=$find->fetchColumn();if($entitlement===false){$this->finish($id,'ignored');return false;}
        $status='active';$grace=null;$expires=$this->periodEnd($object);$cancel=(bool)($object->cancel_at_period_end??false);
        if($type==='invoice.payment_failed'){$status='past_due';$grace=(new \DateTimeImmutable('+30 days'))->format('Y-m-d H:i:s.u');}
        elseif($type==='customer.subscription.deleted'){$status='expired';$expires=(new \DateTimeImmutable())->format('Y-m-d H:i:s.u');$cancel=true;}
        elseif($type==='charge.refunded'){$status='refunded';$expires=(new \DateTimeImmutable())->format('Y-m-d H:i:s.u');}
        $update=$this->db->prepare('UPDATE entitlements SET status=:status,expires_at=COALESCE(:expires,expires_at),grace_ends_at=:grace,cancel_at_period_end=:cancel,last_external_event_id=:event WHERE id=:id');$update->execute(['status'=>$status,'expires'=>$expires,'grace'=>$grace,'cancel'=>$cancel?1:0,'event'=>(string)$event->id,'id'=>$entitlement]);if($status==='active'&&$subscription!=='')$this->db->prepare("UPDATE payment_promotion_allocations SET status='activated',activated_at=COALESCE(activated_at,CURRENT_TIMESTAMP(6)) WHERE stripe_subscription_id=:subscription AND status='payment_sheet_created'")->execute(['subscription'=>$subscription]);$this->finish($id,'processed');return true;
    }

    private function periodEnd(object $object):?string
    {
        $value=$object->current_period_end??($object->lines->data[0]->period->end??($object->items->data[0]->current_period_end??null));return is_numeric($value)?(new \DateTimeImmutable('@'.(int)$value))->format('Y-m-d H:i:s.u'):null;
    }

    private function finish(int $id, string $status): void
    {
        $statement = $this->db->prepare("UPDATE payment_events SET status=:status,processed_at=CURRENT_TIMESTAMP(6) WHERE id=:id AND status='processing'");
        $statement->execute(['status' => $status, 'id' => $id]);
    }
}
