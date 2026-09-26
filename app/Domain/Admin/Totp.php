<?php
declare(strict_types=1);
namespace CareOfID\Domain\Admin;
use InvalidArgumentException;
final class Totp
{
 private const ALPHABET='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
 public function secret():string{return $this->encode(random_bytes(20));}
 public function code(string $secret,?int $time=null):string{return $this->at($secret,intdiv($time??time(),30));}
 public function verify(string $secret,string $code,?int $time=null):?int{$code=preg_replace('/\s+/','',$code)??'';if(!preg_match('/^\d{6}$/',$code))return null;$counter=intdiv($time??time(),30);for($offset=-1;$offset<=1;$offset++){if(hash_equals($this->at($secret,$counter+$offset),$code))return $counter+$offset;}return null;}
 public function uri(string $secret,string $email):string{$label=rawurlencode('CareOfID:'.$email);return 'otpauth://totp/'.$label.'?secret='.rawurlencode($secret).'&issuer=CareOfID&algorithm=SHA1&digits=6&period=30';}
 private function at(string $secret,int $counter):string{$key=$this->decode($secret);$high=intdiv($counter,4294967296);$low=$counter%4294967296;$hash=hash_hmac('sha1',$this->pack32($high).$this->pack32($low),$key,true);$offset=ord($hash[19])&15;$value=((ord($hash[$offset])&127)<<24)|((ord($hash[$offset+1])&255)<<16)|((ord($hash[$offset+2])&255)<<8)|(ord($hash[$offset+3])&255);return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);}
 private function pack32(int $value):string{return pack('N',$value);}
 private function encode(string $bytes):string{$bits='';foreach(str_split($bytes) as $b)$bits.=str_pad(decbin(ord($b)),8,'0',STR_PAD_LEFT);$out='';foreach(str_split($bits,5) as $chunk){$out.=self::ALPHABET[bindec(str_pad($chunk,5,'0'))];}return $out;}
 private function decode(string $value):string{$value=strtoupper(preg_replace('/[^A-Z2-7]/i','',$value)??'');$bits='';foreach(str_split($value) as $char){$position=strpos(self::ALPHABET,$char);if($position===false)throw new InvalidArgumentException('Invalid MFA secret.');$bits.=str_pad(decbin($position),5,'0',STR_PAD_LEFT);}$out='';foreach(str_split($bits,8) as $chunk)if(strlen($chunk)===8)$out.=chr(bindec($chunk));return $out;}
}
