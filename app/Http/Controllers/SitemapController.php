<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Http\Request;use CareOfID\Http\Response;use PDO;
final class SitemapController
{
 public function __construct(private PDO $db,private string $applicationUrl){}
 public function __invoke(Request $request):Response
 {
  $base=rtrim($this->applicationUrl,'/');$urls=[$base.'/',$base.'/about'];$rows=$this->db->query("SELECT c.coid,DATE_FORMAT(c.updated_at,'%Y-%m-%d') last_modified FROM coids c JOIN users u ON u.id=c.user_id WHERE c.status='active' AND c.is_masked=FALSE AND c.deleted_at IS NULL AND u.lifecycle_state='active' AND ((u.account_type='normal' AND u.email_verified_at IS NOT NULL) OR u.account_type='placeholder') AND u.deleted_at IS NULL ORDER BY c.id LIMIT 49998")->fetchAll();$xml="<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";foreach($urls as $url)$xml.='<url><loc>'.$this->escape($url)."</loc></url>\n";foreach($rows as $row)$xml.='<url><loc>'.$this->escape($base.'/'.rawurlencode((string)$row['coid'])).'</loc><lastmod>'.$this->escape((string)$row['last_modified'])."</lastmod></url>\n";$xml.="</urlset>\n";return new Response($xml,200,['Content-Type'=>'application/xml; charset=utf-8','Cache-Control'=>'public, max-age=3600']);
 }
 private function escape(string $value):string{return htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8');}
}
