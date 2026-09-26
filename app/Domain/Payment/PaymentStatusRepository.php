<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use PDO;

final class PaymentStatusRepository
{
    public function __construct(private PDO $db) {}

    public function forUser(int $userId):?array
    {
        $statement=$this->db->prepare("SELECT e.id,e.plan,e.status,e.cancel_at_period_end,e.effective_at,e.initial_paid_at,e.expires_at,e.grace_ends_at,e.stripe_subscription_id,(SELECT r.status FROM payment_refund_requests r WHERE r.entitlement_id=e.id ORDER BY r.id DESC LIMIT 1) refund_status,(SELECT r.requested_at FROM payment_refund_requests r WHERE r.entitlement_id=e.id ORDER BY r.id DESC LIMIT 1) refund_requested_at FROM entitlements e WHERE e.user_id=:user LIMIT 1");
        $statement->execute(['user'=>$userId]);$row=$statement->fetch();return is_array($row)?$row:null;
    }

    public function search(string $query,string $status,int $page=1,int $perPage=25):array
    {
        $allowed=['all','active','past_due','cancelled','refunded','expired'];if(!in_array($status,$allowed,true))$status='all';$query=trim($query);$where=["e.plan='paid'"];$params=[];
        if($query!==''){$where[]="(c.coid_lc LIKE :q_coid OR u.email_normalized LIKE :q_email OR e.stripe_customer_id=:customer OR e.stripe_subscription_id=:subscription)";$like='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],mb_strtolower($query)).'%';$params['q_coid']=$like;$params['q_email']=$like;$params['customer']=$query;$params['subscription']=$query;}
        if($status!=='all'){$where[]='e.status=:status';$params['status']=$status;}$clause=implode(' AND ',$where);
        $count=$this->db->prepare("SELECT COUNT(*) FROM entitlements e JOIN users u ON u.id=e.user_id LEFT JOIN coids c ON c.user_id=u.id WHERE {$clause}");$count->execute($params);$total=(int)$count->fetchColumn();$offset=(max(1,$page)-1)*$perPage;
        $sql="SELECT e.id,e.user_id,e.status,e.cancel_at_period_end,e.effective_at,e.expires_at,e.grace_ends_at,e.stripe_customer_id,e.stripe_subscription_id,u.email_normalized,c.coid,(SELECT r.status FROM payment_refund_requests r WHERE r.entitlement_id=e.id ORDER BY r.id DESC LIMIT 1) refund_status FROM entitlements e JOIN users u ON u.id=e.user_id LEFT JOIN coids c ON c.user_id=u.id WHERE {$clause} ORDER BY e.updated_at DESC,e.id DESC LIMIT :limit OFFSET :offset";$find=$this->db->prepare($sql);foreach($params as $key=>$value)$find->bindValue($key,$value);$find->bindValue('limit',$perPage,PDO::PARAM_INT);$find->bindValue('offset',$offset,PDO::PARAM_INT);$find->execute();return ['results'=>$find->fetchAll(),'total'=>$total,'page'=>max(1,$page),'per_page'=>$perPage];
    }
}
