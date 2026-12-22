<?php
declare(strict_types=1);
namespace CareOfID\Domain\Provider;
use PDO;
final class ProviderRepository
{
    public function __construct(private PDO $database) {}
    public function active(): array { return $this->database->query("SELECT id,slug,display_name,url_template,input_kind FROM providers WHERE moderation_status='active' ORDER BY input_kind,display_name")->fetchAll(); }
    public function administrative(string $status='all'):array{$allowed=['all','pending','active','disabled','rejected'];if(!in_array($status,$allowed,true))$status='all';$sql="SELECT id,slug,display_name,url_template,input_kind,provenance,moderation_status,reviewed_at FROM providers".($status==='all'?'':' WHERE moderation_status=:status').' ORDER BY display_name';$s=$this->database->prepare($sql);$s->execute($status==='all'?[]:['status'=>$status]);return $s->fetchAll();}
    public function administrativePage(string $status='all',int $page=1,int $perPage=25):array{$allowed=['all','pending','active','disabled','rejected'];if(!in_array($status,$allowed,true))$status='all';$where=$status==='all'?'':' WHERE moderation_status=:status';$params=$status==='all'?[]:['status'=>$status];$count=$this->database->prepare('SELECT COUNT(*) FROM providers'.$where);$count->execute($params);$total=(int)$count->fetchColumn();$page=max(1,$page);$offset=($page-1)*$perPage;$s=$this->database->prepare("SELECT id,slug,display_name,url_template,input_kind,provenance,moderation_status,reviewed_at FROM providers{$where} ORDER BY display_name,id LIMIT {$perPage} OFFSET {$offset}");$s->execute($params);return ['results'=>$s->fetchAll(),'total'=>$total,'page'=>$page,'per_page'=>$perPage];}
    public function findAdministrative(int $id):?array{$s=$this->database->prepare('SELECT id,slug,display_name,url_template,input_kind,icon_path,provenance,moderation_status,reviewed_at FROM providers WHERE id=:id LIMIT 1');$s->execute(['id'=>$id]);$r=$s->fetch();return is_array($r)?$r:null;}
    public function findAdministrativeBySlug(string $slug):?array{$s=$this->database->prepare('SELECT id,slug,display_name,url_template,input_kind,icon_path,provenance,moderation_status,reviewed_at FROM providers WHERE slug=:slug LIMIT 1');$s->execute(['slug'=>strtolower(trim($slug))]);$r=$s->fetch();return is_array($r)?$r:null;}
    /** All retained values are editable; only active rows are exposed publicly. */
    public function handles(int $coidId): array { $s=$this->database->prepare("SELECT provider_id,handle_value FROM user_provider_handles WHERE coid_id=:id ORDER BY id"); $s->execute(['id'=>$coidId]); return $s->fetchAll(PDO::FETCH_KEY_PAIR); }
    /** All stored destinations, including disabled and missing providers. */
    public function allStoredDestinations(int $coidId): array
    {
        $s = $this->database->prepare("SELECT h.provider_id,h.handle_value,h.status AS destination_status,p.slug,p.display_name,p.input_kind,p.moderation_status AS provider_status FROM user_provider_handles h LEFT JOIN providers p ON p.id=h.provider_id WHERE h.coid_id=:id ORDER BY h.provider_id");
        $s->execute(['id' => $coidId]);
        return $s->fetchAll();
    }
    public function administrativeHandles(int $coidId):array{$s=$this->database->prepare("SELECT p.display_name,p.slug,p.url_template,p.input_kind,p.moderation_status provider_status,h.handle_value,h.status handle_status FROM user_provider_handles h JOIN providers p ON p.id=h.provider_id WHERE h.coid_id=:id ORDER BY CASE WHEN p.input_kind='url' THEN 1 ELSE 0 END,p.display_name,p.id");$s->execute(['id'=>$coidId]);return $s->fetchAll();}
    public function publicLinks(int $coidId): array { $s=$this->database->prepare("SELECT p.slug,p.display_name,p.url_template,p.input_kind,h.handle_value FROM user_provider_handles h JOIN providers p ON p.id=h.provider_id WHERE h.coid_id=:id AND h.status='active' AND p.moderation_status='active' ORDER BY CASE WHEN p.input_kind='url' THEN 1 ELSE 0 END,p.display_name,p.id"); $s->execute(['id'=>$coidId]); return $s->fetchAll(); }
    public function publicHandle(string $coid, string $provider): ?array { $s=$this->database->prepare(<<<'SQL'
SELECT c.id coid_id,p.id provider_id,p.url_template,h.handle_value
FROM coids c JOIN users u ON u.id=c.user_id JOIN user_provider_handles h ON h.coid_id=c.id JOIN providers p ON p.id=h.provider_id
WHERE c.coid_lc=:coid AND p.slug=:provider AND c.status='active' AND c.is_masked=FALSE AND c.deleted_at IS NULL
AND u.lifecycle_state='active' AND ((u.account_type='normal' AND u.email_verified_at IS NOT NULL) OR u.account_type='placeholder') AND u.deleted_at IS NULL AND h.status='active' AND p.moderation_status='active' LIMIT 1
SQL); $s->execute(['coid'=>$coid,'provider'=>$provider]); $r=$s->fetch(); return is_array($r)?$r:null; }
}
