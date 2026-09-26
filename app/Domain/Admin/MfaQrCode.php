<?php
declare(strict_types=1);
namespace CareOfID\Domain\Admin;
use chillerlan\QRCode\QRCode;use chillerlan\QRCode\QROptions;use chillerlan\QRCode\Output\QRMarkupSVG;
final class MfaQrCode{public function svg(string $uri):string{return (new QRCode(new QROptions(['outputInterface'=>QRMarkupSVG::class,'outputBase64'=>false,'eccLevel'=>'M','addQuietzone'=>true,'quietzoneSize'=>4])))->render($uri);}}
