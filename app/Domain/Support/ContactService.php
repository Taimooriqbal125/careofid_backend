<?php
declare(strict_types=1);
namespace CareOfID\Domain\Support;
use CareOfID\Domain\Account\ActionResult;use CareOfID\Domain\Account\EmailNormalizer;use CareOfID\Infrastructure\Messaging\OutboxRepository;use CareOfID\Infrastructure\Security\RateLimiter;use CareOfID\Support\Clock;use DateInterval;use InvalidArgumentException;use PDO;use Throwable;
final class ContactService
{
 private const CATEGORIES=['general'=>'General question','account'=>'Account or COID support','privacy'=>'Privacy request','billing'=>'Billing or payment','rights'=>'Impersonation or rights issue'];
 public function __construct(private PDO $db,private OutboxRepository $outbox,private RateLimiter $limits,private EmailNormalizer $emails,private Clock $clock,private string $recipient){}
 public static function categories():array{return self::CATEGORIES;}
 public function submit(string $name,string $email,string $category,string $subject,string $message,string $clientKey,string $website='',?string $ip=null):ActionResult
 {
  if(trim($website)!=='')return ActionResult::success('Thank you. Your message has been received.');
  $name=trim((string)preg_replace('/\s+/u',' ',$name));$subject=trim((string)preg_replace('/\s+/u',' ',$subject));$message=trim($message);
  try{$email=$this->emails->normalize($email);}catch(InvalidArgumentException){return ActionResult::failure('Enter a valid email address.');}
  if($name===''||mb_strlen($name)>150)return ActionResult::failure('Enter your name using 150 characters or fewer.');
  if(!isset(self::CATEGORIES[$category]))return ActionResult::failure('Select a valid contact category.');
  if(mb_strlen($subject)<3||mb_strlen($subject)>150)return ActionResult::failure('Enter a subject between 3 and 150 characters.');
  if(mb_strlen($message)<20||mb_strlen($message)>5000)return ActionResult::failure('Enter a message between 20 and 5,000 characters.');
  if(!$this->limits->consume('contact_submit',$clientKey,3,new DateInterval('PT1H'),$this->clock->now()))return ActionResult::failure('Too many messages were submitted. Please try again later.');
  $reference='CF-'.gmdate('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
  $this->db->beginTransaction();
  try{$insert=$this->db->prepare("INSERT INTO contact_tickets(reference_code,name,reply_email_normalized,category,subject,message,submitted_ip) VALUES(:reference,:name,:email,:category,:subject,:message,INET6_ATON(:ip))");$insert->execute(['reference'=>$reference,'name'=>$name,'email'=>$email,'category'=>$category,'subject'=>$subject,'message'=>$message,'ip'=>$ip]);$this->outbox->enqueue('contact_support',$this->recipient,['reference'=>$reference,'name'=>$name,'reply_email'=>$email,'category'=>$category,'category_label'=>self::CATEGORIES[$category],'subject'=>$subject,'message'=>$message]);$this->db->commit();}
  catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
  return ActionResult::success("Thank you. Your message has been received. Reference: {$reference}.");
 }
}
