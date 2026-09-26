<?php
declare(strict_types=1);
namespace CareOfID\Domain\Provider;
final class ProviderProfileUrlParser
{
    public function __construct(private ProviderRepository $providers, private ProviderDestination $destinations) {}
    public function parse(string $input): ?array
    {
        $candidate=trim($input);if($candidate===''||preg_match('/[\x00-\x1F\x7F]/',$candidate))return null;
        if(!preg_match('#^https?://#i',$candidate))$candidate='https://'.$candidate;
        $url=parse_url($candidate);if(!is_array($url)||!in_array(strtolower($url['scheme']??''),['http','https'],true)||empty($url['host'])||isset($url['user'])||isset($url['pass']))return null;
        $host=$this->host($url['host']);$path='/'.ltrim(rawurldecode($url['path']??''),'/');
        foreach($this->providers->active() as $provider){$marker='careofidmarker';$template=str_replace('{handle}',$marker,$provider['url_template']);$parts=parse_url($template);if(!is_array($parts)||$this->host($parts['host']??'')!==$host)continue;$templatePath='/'.ltrim($parts['path']??'','/');$position=strpos($templatePath,$marker);if($position===false)continue;$prefix=substr($templatePath,0,$position);$suffix=substr($templatePath,$position+strlen($marker));if(!str_starts_with($path,$prefix)||($suffix!==''&&!str_ends_with($path,$suffix)))continue;$length=strlen($path)-strlen($prefix)-strlen($suffix);$handle=substr($path,strlen($prefix),$length);try{$this->destinations->build($provider['url_template'],$handle);}catch(\InvalidArgumentException){continue;}return ['slug'=>$provider['slug'],'handle'=>ltrim($handle,'@')];}
        return null;
    }
    private function host(string $host):string{return preg_replace('/^www\./i','',strtolower(rtrim($host,'.')))??'';}
}
