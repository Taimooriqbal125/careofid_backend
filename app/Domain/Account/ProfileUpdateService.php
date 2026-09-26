<?php
declare(strict_types=1);
namespace CareOfID\Domain\Account;
use CareOfID\Infrastructure\Audit\AuditRepository;use CareOfID\Infrastructure\Storage\ProfileImageStorage;use InvalidArgumentException;use PDO;use Throwable;
final class ProfileUpdateService
{
 public function __construct(private PDO $db,private UserProfileRepository $profiles,private ProfileImageStorage $images,private AuditRepository $audit){}
 public function update(int $userId,string $firstName,string $lastName,string $phone,bool $phonePublic,bool $imagePublic,bool $removeImage,?array $upload,string $correlation,?string $ip,string $agent):ActionResult
 {
  $firstName=trim($firstName);$lastName=trim($lastName);if($firstName===''||mb_strlen($firstName)>100)return ActionResult::failure('Enter a valid first or display name.');if(mb_strlen($lastName)>100)return ActionResult::failure('Enter a valid last name or suffix.');$phone=trim($phone);if($phone!==''&&!preg_match('/^\+[1-9][0-9]{7,14}$/',$phone))return ActionResult::failure('Use international E.164 format, for example +12125550123.');if($phone===''&&$phonePublic)return ActionResult::failure('Enter a phone number before making it public.');$newImage=null;
  try{if($upload!==null&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$newImage=$this->images->store($upload);}catch(InvalidArgumentException $e){return ActionResult::failure($e->getMessage());}catch(\RuntimeException){return ActionResult::failure('Profile picture storage is temporarily unavailable. Please try again.');}
  $this->db->beginTransaction();try{$current=$this->profiles->find($userId,true);if($current===null){$this->db->rollBack();$this->images->delete($newImage);return ActionResult::failure('Your active profile could not be found.');}$old=$current['profile_image_path'];$image=$removeImage?null:($newImage??$old);if($image===null&&$imagePublic){$this->db->rollBack();$this->images->delete($newImage);return ActionResult::failure('Upload a profile picture before making it public.');}$this->profiles->update($userId,$firstName,$lastName===''?null:$lastName,$phone===''?null:$phone,$phonePublic,$image,$imagePublic);$this->audit->userEvent($userId,'profile.updated','user',$userId,$correlation,$ip,$agent,['name_changed'=>$firstName!==$current['first_name']||$lastName!==(string)($current['last_name']??''),'phone_present'=>$phone!=='','phone_public'=>$phonePublic,'image_present'=>$image!==null,'image_public'=>$imagePublic]);$this->db->commit();if(($removeImage||$newImage!==null)&&is_string($old)&&$old!==$image)$this->images->delete($old);return ActionResult::success('Profile settings saved.');}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();$this->images->delete($newImage);throw $e;}
 }
}
