<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\SuperadminCoidRepository;
use CareOfID\Domain\Admin\SuperadminCoidService;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class SuperadminCoidController
{
    public function __construct(private AuthenticatedAdmin $auth, private AdminLoginService $login, private SuperadminCoidRepository $coids, private SuperadminCoidService $service, private ProviderRepository $providers, private Session $session, private PageRenderer $views, private DestinationLimitRepository $limits) {}

    public function index(Request $request): Response
    {
        if (!$this->administrator()) return $this->denied();
        $query = trim((string) ($request->query['q'] ?? ''));
        $status = (string) ($request->query['status'] ?? 'all');
        $type = (string) ($request->query['type'] ?? 'all');
        $visibility = (string) ($request->query['visibility'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $data = $this->coids->search($query, $status, $type, $visibility, $page, 25);
        $items = '';
        foreach ($data['results'] as $row) {
            $id = (int) $row['id'];
            $coid = PageRenderer::escape($row['coid']);
            $name = PageRenderer::escape(trim((string) $row['first_name'] . ' ' . (string) ($row['last_name'] ?? '')));
            $kind = PageRenderer::escape($row['account_type']);
            $state = PageRenderer::escape($row['status']);
            $visibilityLabel = (bool) $row['is_masked'] ? 'hidden' : 'visible';
            $items .= "<li class=\"result-card\"><a href=\"/admin/coids/edit?id={$id}\"><strong>{$coid}</strong><span>{$name} · {$kind} · {$state} · {$visibilityLabel}</span></a></li>";
        }
        if ($items === '') $items = '<li>No matching COIDs.</li>';
        $filters = ['q' => $query, 'status' => $status, 'type' => $type, 'visibility' => $visibility];
        $pages = max(1, (int) ceil($data['total'] / $data['per_page']));
        $previous = $page > 1 ? '<a href="?' . PageRenderer::escape(http_build_query($filters + ['page' => $page - 1])) . '">← Previous</a>' : '<span></span>';
        $next = $page < $pages ? '<a href="?' . PageRenderer::escape(http_build_query($filters + ['page' => $page + 1])) . '">Next →</a>' : '<span></span>';
        $pagination = "<nav class=\"pagination\">{$previous}<span>Page {$page} of {$pages} · {$data['total']} COIDs</span>{$next}</nav>";
        $q = PageRenderer::escape($query);
        $statusFilter = $this->dropdown('status', ['all' => 'Any status', 'active' => 'Active', 'inactive' => 'Inactive'], $status);
        $typeFilter = $this->dropdown('type', ['all' => 'Any account type', 'normal' => 'Registered user', 'placeholder' => 'Administrative placeholder'], $type);
        $visibilityFilter = $this->dropdown('visibility', ['all' => 'Any visibility', 'public' => 'Publicly visible', 'hidden' => 'Hidden/deactivated'], $visibility);
        $message = $this->notices();
        $content = "<section class=\"card\"><nav class=\"page-actions\"><a href=\"/admin\">← Administrator dashboard</a></nav><h1>Manage all COIDs</h1>{$message}<form method=\"get\" action=\"/admin/coids\"><div class=\"field\"><label for=\"q\">COID, owner, email, or phone</label><input id=\"q\" name=\"q\" value=\"{$q}\" maxlength=\"254\"></div><fieldset class=\"search-filters\"><legend>Filter results</legend><div class=\"filter-group\"><span class=\"field-label\">Status</span>{$statusFilter}</div><div class=\"filter-group\"><span class=\"field-label\">Account type</span>{$typeFilter}</div><div class=\"filter-group\"><span class=\"field-label\">Visibility</span>{$visibilityFilter}</div></fieldset><div class=\"filter-actions\"><button>Apply filters</button><a href=\"/admin/coids\">Clear filters</a></div></form><ul class=\"search-results\">{$items}</ul>{$pagination}</section>";
        return Response::html($this->views->page('Manage all COIDs', $content))->withHeader('Cache-Control', 'no-store');
    }

    public function edit(Request $request): Response
    {
        if (!$this->administrator()) return $this->denied();
        $id = $this->id($request->query['id'] ?? null);
        $coid = $id ? $this->coids->find($id) : null;
        if ($coid === null) return Response::html('Not found', 404);
        $values = $this->providers->handles($id);
        $rows = '';
        foreach ($this->providers->active() as $providerRow) {
            $provider = (int) $providerRow['id'];
            $name = PageRenderer::escape($providerRow['display_name']);
            $value = PageRenderer::escape((string) ($values[$provider] ?? ''));
            $url = ($providerRow['input_kind'] ?? 'handle') === 'url';
            $linkedIn = ($providerRow['slug'] ?? '') === 'linkedin';
            $type = $url ? 'url' : 'text';
            $max = $url ? 500 : ($linkedIn ? 108 : 100);
            $placeholder = $linkedIn ? ' placeholder="in/username or company/company-name"' : '';
            $help = $linkedIn ? '<p class="help">Use <code>in/username</code> or <code>company/company-name</code>.</p>' : '';
            $rows .= "<div class=\"field\"><label for=\"provider-{$provider}\">{$name}</label><input type=\"{$type}\" id=\"provider-{$provider}\" name=\"handles[{$provider}]\" value=\"{$value}\" maxlength=\"{$max}\" autocomplete=\"off\" data-1p-ignore data-lpignore=\"true\"{$placeholder}>{$help}</div>";
        }
        $csrf = PageRenderer::escape($this->session->token());
        $display = PageRenderer::escape($coid['coid']);
        $first = PageRenderer::escape($coid['first_name']);
        $last = PageRenderer::escape((string) ($coid['last_name'] ?? ''));
        $phone = PageRenderer::escape((string) ($coid['phone_e164'] ?? ''));
        $phonePublic = (bool) $coid['is_phone_public'] ? ' checked' : '';
        $imagePublic = (bool) $coid['is_profile_image_public'] ? ' checked' : '';
        $imageStatus = $coid['profile_image_path'] ? '<p class="help">A profile picture is currently stored.</p><label class="choice"><input type="checkbox" name="remove_image" value="1"> Remove current picture</label>' : '<p class="help">No profile picture is currently stored.</p>';
        $statusDropdown = $this->dropdown('status', ['active' => 'Active', 'inactive' => 'Inactive'], (string) $coid['status']);
        $masked = (bool) $coid['is_masked'] ? ' checked' : '';
        $claimable = (bool) $coid['is_claimable'] ? ' checked' : '';
        $claimControl = $coid['account_type'] === 'placeholder' ? "<label class=\"choice\"><input type=\"checkbox\" name=\"claimable\" value=\"1\"{$claimable}> Claimable placeholder</label>" : '';
        $message = $this->notices();
        $history = $this->history($id);
        $identity = $this->auth->identity();
        $emailControl='';
        if($identity!==null&&$identity['role']==='superadmin'){$email=PageRenderer::escape((string)($coid['email_normalized']??''));$required=$coid['account_type']==='normal'?' required':'';$emailControl="<div class=\"field\"><label for=\"owner-email\">Owner email address</label><input id=\"owner-email\" name=\"email\" type=\"email\" value=\"{$email}\" maxlength=\"254\"{$required}><p class=\"help\">Changing this address signs the owner out and is recorded in the audit history. Claimable placeholders may remain email-less.</p></div>";}
        $limitControl = '';
        if ($identity !== null && $identity['role'] === 'superadmin') {
            $globalLimit = $this->limits->globalFreeLimit();
            $override = $coid['destination_limit_override'] === null ? null : (int) $coid['destination_limit_override'];
            $shownLimit = $override ?? $globalLimit;
            $defaultChecked = $override === null ? ' checked' : '';
            $limitDisabled = $override === null ? ' disabled' : '';
            $activeCount = (int) $coid['active_destination_count'];
            $limitControl = <<<HTML
<hr><h2>COID destination limit</h2><p>This COID uses {$activeCount} destinations. The standard free destination limit is {$globalLimit}; leave “Use standard free limit” selected unless a special limit is required.</p><form method="post" action="/admin/coids/destination-limit" autocomplete="off" data-coid-limit-form data-current-count="{$activeCount}" data-default-limit="{$globalLimit}"><input type="hidden" name="_csrf" value="{$csrf}"><input type="hidden" name="id" value="{$id}"><label class="choice"><input type="checkbox" name="use_default" value="1"{$defaultChecked} data-limit-toggle> Use standard free limit ({$globalLimit})</label><div class="field"><label for="destination-limit">Special limit for this COID</label><input id="destination-limit" name="limit" type="number" min="1" max="100" value="{$shownLimit}" required data-limit-input{$limitDisabled}></div><div class="alert alert-error" data-limit-warning hidden><strong>Warning:</strong> This is below the COID’s {$activeCount} existing destinations. Existing destinations will remain, but the owner cannot save further changes until usage is within the limit.</div><div class="field"><label for="limit-reason">Reason for limit change</label><textarea id="limit-reason" name="reason" minlength="10" maxlength="1000" required></textarea></div><div class="field"><label for="limit-password">Confirm administrator password</label><input id="limit-password" name="password" type="password" autocomplete="off" required></div><button>Save COID limit</button></form>
HTML;
        }
        $content = <<<HTML
<section class="card auth-card"><nav class="page-actions"><a href="/admin/coids">← All COIDs</a><a href="/{$display}">Public profile</a></nav><h1>Manage {$display}</h1>{$message}
<form method="post" action="/admin/coids/update" enctype="multipart/form-data" autocomplete="off"><div class="autofill-trap" aria-hidden="true"><input type="text" name="admin_username_decoy" autocomplete="username" tabindex="-1"><input type="password" name="admin_password_decoy" autocomplete="current-password" tabindex="-1"></div><input type="hidden" name="_csrf" value="{$csrf}"><input type="hidden" name="id" value="{$id}">
<div class="field"><label for="coid">COID</label><input id="coid" name="coid" value="{$display}" maxlength="32" required></div>
<div class="field"><label for="first">First/display name</label><input id="first" name="first_name" value="{$first}" maxlength="100" required></div>
<div class="field"><label for="last">Last name/suffix <span class="help">(optional)</span></label><input id="last" name="last_name" value="{$last}" maxlength="100"></div>
{$emailControl}
<div class="field"><span class="field-label">Status</span>{$statusDropdown}</div><label class="choice"><input type="checkbox" name="masked" value="1"{$masked}> Hide from public view</label>{$claimControl}
<h2>Phone and picture</h2><div class="field"><label for="phone">Phone number <span class="help">(optional)</span></label><input id="phone" name="phone" type="tel" value="{$phone}" maxlength="16" inputmode="tel" placeholder="+12125550123"><p class="help">Use international E.164 format beginning with + and country code, without spaces.</p><label class="choice"><input type="checkbox" name="phone_public" value="1"{$phonePublic}> Show phone on public profile</label></div>
<div class="field"><label for="profile_image">Replace profile picture <span class="help">(optional)</span></label><input id="profile_image" name="profile_image" type="file" accept="image/jpeg,image/png,image/webp"><p class="help">JPEG, PNG, or WebP; 2 MB maximum; 64×64 to 4096×4096 pixels.</p>{$imageStatus}<label class="choice"><input type="checkbox" name="image_public" value="1"{$imagePublic}> Show picture on public profile</label></div>
<h2>Destinations</h2>{$rows}<div class="field"><label for="reason">Reason for change</label><textarea id="reason" name="reason" minlength="10" maxlength="1000" required></textarea></div><div class="field"><label for="password">Confirm administrator password</label><input id="password" name="password" type="password" autocomplete="off" data-1p-ignore data-lpignore="true" required></div><button>Save all changes</button></form>
{$limitControl}<hr><h2>Administrative history and reasons</h2>{$history}<hr><h2>Deactivate COID</h2><p>Immediately removes the COID from public view without destroying ownership or history.</p><form method="post" action="/admin/coids/deactivate" autocomplete="off"><div class="autofill-trap" aria-hidden="true"><input type="text" name="delete_username_decoy" autocomplete="username" tabindex="-1"><input type="password" name="delete_password_decoy" autocomplete="current-password" tabindex="-1"></div><input type="hidden" name="_csrf" value="{$csrf}"><input type="hidden" name="id" value="{$id}"><div class="field"><label for="delete-reason">Deactivation reason</label><textarea id="delete-reason" name="reason" minlength="10" maxlength="1000" required></textarea></div><div class="field"><label for="delete-password">Confirm administrator password</label><input id="delete-password" name="password" type="password" autocomplete="off" data-1p-ignore data-lpignore="true" required></div><button class="button-danger">Deactivate COID</button></form></section>
HTML;
        return Response::html($this->views->page('Manage ' . $display, $content))->withHeader('Cache-Control', 'no-store');
    }

    public function update(Request $request): Response { return $this->write($request, false); }
    public function deactivate(Request $request): Response { return $this->write($request, true); }

    private function write(Request $request, bool $deactivate): Response
    {
        $identity = $this->administrator();
        if ($identity === null) return $this->denied();
        $id = $this->id($request->form['id'] ?? null);
        $csrf = is_string($request->form['_csrf'] ?? null) ? $request->form['_csrf'] : '';
        if ($id === null || !$this->session->validateToken($csrf)) return Response::redirect('/admin/coids', 303);
        if (!$this->login->confirm($identity['id'], (string) ($request->form['password'] ?? ''))) {
            $this->session->flash('admin_error', 'Password confirmation failed.');
            return Response::redirect('/admin/coids/edit?id=' . $id, 303);
        }
        $result = $deactivate
            ? $this->service->deactivate($identity['id'], $id, (string) ($request->form['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent)
            : $this->service->update($identity['id'], $id, (string) ($request->form['coid'] ?? ''), (string) ($request->form['first_name'] ?? ''), (string) ($request->form['last_name'] ?? ''), (string) ($request->form['status'] ?? ''), isset($request->form['masked']), isset($request->form['claimable']), is_array($request->form['handles'] ?? null) ? $request->form['handles'] : [], (string) ($request->form['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent, (string) ($request->form['phone'] ?? ''), isset($request->form['phone_public']), isset($request->form['image_public']), isset($request->form['remove_image']), is_array($request->files['profile_image'] ?? null) ? $request->files['profile_image'] : null, array_key_exists('email',$request->form)?(string)$request->form['email']:null);
        $this->session->flash($result->successful ? 'admin_message' : 'admin_error', $result->message);
        return Response::redirect('/admin/coids/edit?id=' . $id, 303);
    }

    private function dropdown(string $name, array $options, string $current): string
    {
        if (!isset($options[$current])) $current = array_key_first($options);
        $html = '<details class="custom-select"><summary><span>' . PageRenderer::escape($options[$current]) . '</span></summary><div class="custom-options">';
        foreach ($options as $value => $label) {
            $checked = $value === $current ? ' checked' : '';
            $id = 'admin-' . $name . '-' . $value;
            $html .= '<label for="' . $id . '"><input id="' . $id . '" type="radio" name="' . $name . '" value="' . PageRenderer::escape($value) . '"' . $checked . ' data-label="' . PageRenderer::escape($label) . '"> ' . PageRenderer::escape($label) . '</label>';
        }
        return $html . '</div></details>';
    }

    private function administrator(): ?array { $identity = $this->auth->identity(); return $identity !== null && in_array($identity['role'], ['admin', 'superadmin'], true) ? $identity : null; }
    private function denied(): Response { return Response::html('Forbidden', 403)->withHeader('Cache-Control', 'no-store'); }
    private function id(mixed $value): ?int { $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]); return $id === false ? null : (int) $id; }
    private function notices(): string { $message = $this->session->pullFlash('admin_message'); $error = $this->session->pullFlash('admin_error'); return $message ? '<div class="alert alert-success">' . PageRenderer::escape($message) . '</div>' : ($error ? '<div class="alert alert-error">' . PageRenderer::escape($error) . '</div>' : ''); }
    private function history(int $id): string { $items=''; foreach($this->coids->history($id) as $event){$detail=json_decode((string)$event['detail'],true);$reason=is_array($detail)?trim((string)($detail['reason']??'')):'';$reason=$reason===''?'No reason recorded.':$reason;$items.='<li><strong>'.PageRenderer::escape($event['action']).'</strong> · '.PageRenderer::escape((string)($event['administrator_email']??'Administrator')).' · '.PageRenderer::escape($event['created_at']).'<br>'.PageRenderer::escape($reason).'</li>';} return $items===''?'<p>No administrative history recorded.</p>':'<ol class="admin-history">'.$items.'</ol>'; }
}
