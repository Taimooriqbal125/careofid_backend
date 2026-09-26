<?php
declare(strict_types=1);
namespace CareOfID\Domain\Account;
use PDO;
final class UserProfileRepository
{
 public function __construct(private PDO $db){}
 public function find(int $userId,bool $lock=false):?array{$sql="SELECT id,first_name,last_name,phone_e164,is_phone_public,profile_image_path,is_profile_image_public FROM users WHERE id=:id AND account_type='normal' AND lifecycle_state='active' AND deleted_at IS NULL".($lock?' FOR UPDATE':'');$s=$this->db->prepare($sql);$s->execute(['id'=>$userId]);$row=$s->fetch();return is_array($row)?$row:null;}
 public function update(int $userId,string $firstName,?string $lastName,?string $phone,bool $phonePublic,?string $image,bool $imagePublic):void{$s=$this->db->prepare('UPDATE users SET first_name=:first,last_name=:last,phone_e164=:phone,is_phone_public=:phone_public,profile_image_path=:image,is_profile_image_public=:image_public WHERE id=:id');$s->execute(['first'=>$firstName,'last'=>$lastName,'phone'=>$phone,'phone_public'=>$phonePublic?1:0,'image'=>$image,'image_public'=>$imagePublic?1:0,'id'=>$userId]);}
}
