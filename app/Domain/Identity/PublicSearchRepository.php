<?php
declare(strict_types=1);
namespace CareOfID\Domain\Identity;
use PDO;
final class PublicSearchRepository
{
    public function __construct(private PDO $db) {}
    public function search(string $query,int $page=1,int $perPage=10,?array $providerMatch=null,string $scope='all',string $providerFilter='',string $sort='relevance',?string $phoneMatch=null):array
    {
        $page=max(1,min(100,$page));$perPage=max(1,min(20,$perPage));$offset=($page-1)*$perPage;
        $scope=in_array($scope,['all','coid','name','phone'],true)?$scope:'all';$sort=in_array($sort,['relevance','coid','name'],true)?$sort:'relevance';
        $escaped=str_replace(['=','%','_'],['==','=%','=_'],$query);$contains='%'.$escaped.'%';$prefix=$escaped.'%';$slug=$providerMatch['slug']??'';$handle=$providerMatch['handle']??'';
        $matches=[];if(in_array($scope,['all','coid'],true))$matches[]="c.coid_lc LIKE :contains ESCAPE '='";if(in_array($scope,['all','name'],true))$matches[]="CONCAT_WS(' ',u.first_name,u.last_name) LIKE :contains_name ESCAPE '='";if($scope==='all')$matches[]="EXISTS (SELECT 1 FROM user_provider_handles h JOIN providers p ON p.id=h.provider_id WHERE h.coid_id=c.id AND h.status='active' AND p.moderation_status='active' AND p.slug=:provider_slug AND h.handle_value=:provider_handle)";if(in_array($scope,['all','phone'],true))$matches[]="(u.is_phone_public=TRUE AND u.phone_e164=:phone_match)";
        $providerClause=$providerFilter===''?'':" AND EXISTS (SELECT 1 FROM user_provider_handles hf JOIN providers pf ON pf.id=hf.provider_id WHERE hf.coid_id=c.id AND hf.status='active' AND pf.moderation_status='active' AND pf.slug=:filter_provider)";
        $relevance="(EXISTS (SELECT 1 FROM user_provider_handles hx JOIN providers px ON px.id=hx.provider_id WHERE hx.coid_id=c.id AND hx.status='active' AND px.moderation_status='active' AND px.slug=:rank_slug AND hx.handle_value=:rank_handle)) DESC, (c.coid_lc=:exact) DESC, (c.coid_lc LIKE :prefix ESCAPE '=') DESC, c.coid_lc ASC, c.id ASC";
        $order=$sort==='coid'?'c.coid_lc ASC, c.id ASC':($sort==='name'?'u.last_name ASC, u.first_name ASC, c.coid_lc ASC, c.id ASC':$relevance);
        $sql="SELECT c.coid,u.first_name,u.last_name,u.profile_image_path FROM coids c JOIN users u ON u.id=c.user_id WHERE c.status='active' AND c.is_masked=FALSE AND c.deleted_at IS NULL AND u.lifecycle_state='active' AND ((u.account_type='normal' AND u.email_verified_at IS NOT NULL) OR u.account_type='placeholder') AND u.deleted_at IS NULL AND (".implode(' OR ',$matches)."){$providerClause} ORDER BY {$order} LIMIT :limit OFFSET :offset";
        $s=$this->db->prepare($sql);if(in_array($scope,['all','coid'],true))$s->bindValue('contains',$contains);if(in_array($scope,['all','name'],true))$s->bindValue('contains_name',$contains);if($scope==='all'){$s->bindValue('provider_slug',$slug);$s->bindValue('provider_handle',$handle);}if(in_array($scope,['all','phone'],true))$s->bindValue('phone_match',$phoneMatch??'');if($providerFilter!=='')$s->bindValue('filter_provider',$providerFilter);if($sort==='relevance'){$s->bindValue('rank_slug',$slug);$s->bindValue('rank_handle',$handle);$s->bindValue('exact',mb_strtolower($query));$s->bindValue('prefix',$prefix);}$s->bindValue('limit',$perPage+1,PDO::PARAM_INT);$s->bindValue('offset',$offset,PDO::PARAM_INT);$s->execute();$rows=$s->fetchAll();$hasMore=count($rows)>$perPage;if($hasMore)array_pop($rows);return ['results'=>$rows,'page'=>$page,'has_more'=>$hasMore];
    }
}
