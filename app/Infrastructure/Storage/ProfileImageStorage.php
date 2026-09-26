<?php
declare(strict_types=1);
namespace CareOfID\Infrastructure\Storage;
use InvalidArgumentException;
final class ProfileImageStorage
{
 private const MAX_BYTES=2097152;
 public function __construct(private string $directory){}
 public function store(array $file):string
 {
  $error=$file['error']??UPLOAD_ERR_NO_FILE;if($error===UPLOAD_ERR_NO_FILE)throw new InvalidArgumentException('No profile picture was uploaded.');if($error!==UPLOAD_ERR_OK)throw new InvalidArgumentException('The profile picture upload failed.');$tmp=$file['tmp_name']??'';$size=(int)($file['size']??0);if(!is_string($tmp)||!is_file($tmp)||$size<1||$size>self::MAX_BYTES)throw new InvalidArgumentException('Profile pictures must be 2 MB or smaller.');$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);$types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];if(!isset($types[$mime]))throw new InvalidArgumentException('Use a JPEG, PNG, or WebP profile picture.');$dimensions=@getimagesize($tmp);if(!is_array($dimensions)||$dimensions[0]<64||$dimensions[1]<64||$dimensions[0]>4096||$dimensions[1]>4096)throw new InvalidArgumentException('Profile pictures must be between 64×64 and 4096×4096 pixels.');if(!is_dir($this->directory)&&!@mkdir($this->directory,0755,true)&&!is_dir($this->directory))throw new \RuntimeException('Profile image storage is unavailable.');if(!is_writable($this->directory))throw new \RuntimeException('Profile image storage is unavailable.');$name=bin2hex(random_bytes(24)).'.'.$types[$mime];$target=$this->directory.'/'.$name;$moved=is_uploaded_file($tmp)?@move_uploaded_file($tmp,$target):@rename($tmp,$target);if(!$moved)throw new \RuntimeException('Profile picture could not be stored.');@chmod($target,0640);return $name;
 }
 public function delete(?string $name):void{if($name===null||!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/',$name))return;$path=$this->directory.'/'.$name;if(is_file($path))@unlink($path);}
 public function path(string $name):?string{if(!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/',$name))return null;$path=$this->directory.'/'.$name;return is_file($path)?$path:null;}
}
