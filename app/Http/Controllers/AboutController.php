<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Http\View\PageRenderer;
final class AboutController
{
 public function __construct(private PageRenderer $views){}
 public function __invoke(Request $r):Response
 {
  $content=<<<'HTML'
<section class="card legal-page about-page">
<img class="about-logo" src="/assets/careofid-logo.png" alt="CareOfID logo" width="112" height="112">
<h1>About CareOfID™</h1>
<p class="lead">One memorable COID. One public profile for the online destinations you choose.</p>

<h2>What CareOfID does</h2>
<p>CareOfID helps people and organizations bring selected social profiles, websites and other online destinations together in a concise COID Profile. Instead of sharing several unrelated links, you can share your COID Profile address or its QR code.</p>

<h2>How it works</h2>
<ol>
<li>Create and verify your CareOfID account.</li>
<li>Choose an available COID.</li>
<li>Add the destinations you want people to find.</li>
<li>Choose whether optional profile details are publicly visible.</li>
<li>Share your COID Profile link or QR code.</li>
</ol>

<h2>Your information and choices</h2>
<p>Your sign-in email and password are account information and are not displayed on your public profile. Optional details, such as your phone number and profile picture, are public only when you choose to make them visible. You can update your profile and destination settings from your dashboard.</p>

<h2>Identifiers, trust and reporting</h2>
<p>A COID is a CareOfID platform identifier. It is not by itself proof of identity, trademark ownership, endorsement or affiliation. CareOfID supports administrator-reviewed ownership claims and provides a process for reporting impersonation, infringement and other concerns.</p>

<h2>Available wherever you browse</h2>
<p>CareOfID uses a responsive design for modern desktop and mobile browsers and supported mobile WebView applications.</p>

<h2>Get in touch</h2>
<p>Questions, suggestions and service requests are welcome through the <a href="/contact">Contact CareOfID</a> form or by email at <a href="mailto:info@careofid.com">info@careofid.com</a>.</p>
</section>
HTML;
  return Response::html($this->views->publicPage('About',$content,'/about','Learn how CareOfID brings your selected online destinations into one COID profile, with privacy controls and a QR code for sharing.'))->withHeader('Cache-Control','public, max-age=300');
 }
}
