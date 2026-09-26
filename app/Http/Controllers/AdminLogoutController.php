<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Http\Session;
final class AdminLogoutController{public function __construct(private Session $session){}public function __invoke(Request $r):Response{if($this->session->validateToken(is_string($r->form['_csrf']??null)?$r->form['_csrf']:''))$this->session->logout();return Response::redirect('/admin/login',303);}}
