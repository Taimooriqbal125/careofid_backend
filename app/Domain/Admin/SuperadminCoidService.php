<?php
declare(strict_types=1);

namespace CareOfID\Domain\Admin;

use CareOfID\Domain\Account\ActionResult;
use CareOfID\Domain\Identity\CoidValidator;
use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Storage\ProfileImageStorage;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class SuperadminCoidService
{
    public function __construct(
        private PDO $db,
        private CoidValidator $coids,
        private ProviderRepository $providers,
        private ProviderDestination $destinations,
        private AuditRepository $audit,
        private ?ProfileImageStorage $images = null
    ) {}

    public function update(
        int $adminId, int $coidId, string $requested, string $first, string $last,
        string $status, bool $masked, bool $claimable, ?array $submitted, string $reason,
        string $correlationId, ?string $ip, string $agent, string $phone = '',
        bool $phonePublic = false, bool $imagePublic = false, bool $removeImage = false,
        ?array $upload = null, ?string $email = null
    ): ActionResult {
        try {
            $coid = $this->coids->validate($requested);
            $first = $this->name($first, 'first');
            $last = $this->optionalName($last);
            if (!in_array($status, ['active', 'inactive'], true)) throw new InvalidArgumentException('Invalid COID status.');
            $reason = $this->reason($reason);
            $phone = trim($phone);
            if($email!==null){$email=mb_strtolower(trim($email));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid owner email address.');}
            if ($phone !== '' && !preg_match('/^\+[1-9][0-9]{7,14}$/', $phone)) throw new InvalidArgumentException('Use international E.164 format, for example +12125550123.');
            if ($phone === '' && $phonePublic) throw new InvalidArgumentException('Enter a phone number before making it public.');
            $allowed = [];
            if ($submitted !== null) foreach ($this->providers->active() as $provider) $allowed[(string) $provider['id']] = $provider;
            $clean = [];
            foreach ($submitted ?? [] as $id => $value) {
                if (!isset($allowed[(string) $id]) || !is_string($value)) throw new InvalidArgumentException('Invalid destination submission.');
                $value = trim($value);
                if (($allowed[(string) $id]['input_kind'] ?? 'handle') === 'handle') $value = ltrim($value, '@');
                if ($value !== '') {
                    $this->destinations->build($allowed[(string) $id]['url_template'], $value);
                    $clean[(int) $id] = $value;
                }
            }
        } catch (InvalidArgumentException $exception) {
            return ActionResult::failure($exception->getMessage());
        }

        $newImage = null;
        try {
            if ($upload !== null && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($this->images === null) return ActionResult::failure('Profile picture storage is unavailable.');
                $newImage = $this->images->store($upload);
            }
        } catch (InvalidArgumentException $exception) {
            return ActionResult::failure($exception->getMessage());
        } catch (\RuntimeException) {
            return ActionResult::failure('Profile picture storage is temporarily unavailable. Please try again.');
        }

        $oldImage = null;
        $this->db->beginTransaction();
        try {
            if (!$this->authorized($adminId)) {
                $this->db->rollBack();
                $this->images?->delete($newImage);
                return ActionResult::failure('Administrator authorization is required.');
            }
            $lock = $this->db->prepare('SELECT c.id,c.user_id,c.is_claimable,u.account_type,u.profile_image_path,u.email_normalized FROM coids c JOIN users u ON u.id=c.user_id WHERE c.id=:id AND c.deleted_at IS NULL FOR UPDATE');
            $lock->execute(['id' => $coidId]);
            $row = $lock->fetch();
            if (!is_array($row)) {
                $this->db->rollBack();
                $this->images?->delete($newImage);
                return ActionResult::failure('COID not found.');
            }
            $oldImage = is_string($row['profile_image_path']) ? $row['profile_image_path'] : null;
            $image = $removeImage ? null : ($newImage ?? $oldImage);
            if ($image === null && $imagePublic) {
                $this->db->rollBack();
                $this->images?->delete($newImage);
                return ActionResult::failure('Upload a profile picture before making it public.');
            }
            $claimable = $row['account_type'] === 'placeholder' ? $claimable : false;
            if ((bool) $row['is_claimable'] && !$claimable) {
                $pending = $this->db->prepare("SELECT id FROM coid_claims WHERE coid_id=:coid AND status='pending' LIMIT 1 FOR UPDATE");
                $pending->execute(['coid' => $coidId]);
                if ($pending->fetchColumn() !== false) {
                    $this->db->rollBack();
                    $this->images?->delete($newImage);
                    return ActionResult::failure('Resolve all pending ownership claims before making this COID not claimable.');
                }
            }
            $emailChanged=false;
            if($email!==null){$role=$this->db->prepare("SELECT role FROM admin_users WHERE id=:id");$role->execute(['id'=>$adminId]);if($role->fetchColumn()!=='superadmin'){ $this->db->rollBack();$this->images?->delete($newImage);return ActionResult::failure('Only a Superadmin may change an owner email address.');}if($row['account_type']==='normal'&&$email===''){ $this->db->rollBack();$this->images?->delete($newImage);return ActionResult::failure('A registered user must have an email address.');}$emailChanged=$email!==($row['email_normalized']??'');}
            $user = $this->db->prepare('UPDATE users SET first_name=:first,last_name=:last,phone_e164=:phone,is_phone_public=:phone_public,profile_image_path=:image,is_profile_image_public=:image_public,email_normalized=CASE WHEN :change_email=1 THEN :email ELSE email_normalized END,session_version=session_version+IF(:change_email_again=1,1,0) WHERE id=:id');
            $user->execute(['first' => $first, 'last' => $last, 'phone' => $phone === '' ? null : $phone, 'phone_public' => $phonePublic ? 1 : 0, 'image' => $image, 'image_public' => $imagePublic ? 1 : 0,'change_email'=>$email!==null?1:0,'change_email_again'=>$emailChanged?1:0,'email'=>$email===''?null:$email, 'id' => $row['user_id']]);
            $update = $this->db->prepare('UPDATE coids SET destination_set_version=destination_set_version+IF(status<>:version_status,1,0),coid=:coid,coid_lc=:canonical,status=:status,is_masked=:masked,is_claimable=:claimable WHERE id=:id');
            $update->bindValue('version_status', $status);
            $update->bindValue('coid', $coid->display);
            $update->bindValue('canonical', $coid->canonical);
            $update->bindValue('status', $status);
            $update->bindValue('masked', $masked, PDO::PARAM_BOOL);
            $update->bindValue('claimable', $claimable, PDO::PARAM_BOOL);
            $update->bindValue('id', $coidId, PDO::PARAM_INT);
            $update->execute();
            if ($submitted !== null) {
                $this->db->prepare('DELETE FROM user_provider_handles WHERE coid_id=:id')->execute(['id' => $coidId]);
                $insert = $this->db->prepare("INSERT INTO user_provider_handles(coid_id,provider_id,handle_value,status) VALUES(:coid,:provider,:value,'active')");
                foreach ($clean as $provider => $value) $insert->execute(['coid' => $coidId, 'provider' => $provider, 'value' => $value]);
                $this->db->prepare('UPDATE coids SET destination_set_version=destination_set_version+1 WHERE id=:id')->execute(['id' => $coidId]);
            }
            $this->audit->adminEvent($adminId, 'coid.superadmin_updated', 'coid', $coidId, $correlationId, $ip, $agent, ['destination_count' => $submitted === null ? null : count($clean), 'status' => $status, 'masked' => $masked, 'claimable' => $claimable, 'phone_present' => $phone !== '', 'phone_public' => $phonePublic, 'image_present' => $image !== null, 'image_public' => $imagePublic,'owner_email_changed'=>$emailChanged, 'reason' => $reason]);
            $this->db->commit();
            if (($removeImage || $newImage !== null) && $oldImage !== null && $oldImage !== $image) $this->images?->delete($oldImage);
            return ActionResult::success('COID, profile, and destinations were updated.');
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->images?->delete($newImage);
            if ($exception->getCode() === '23000') return ActionResult::failure('That COID is unavailable.');
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->images?->delete($newImage);
            throw $exception;
        }
    }

    public function deactivate(int $adminId, int $coidId, string $reason, string $correlationId, ?string $ip, string $agent): ActionResult
    {
        try { $reason = $this->reason($reason); }
        catch (InvalidArgumentException $exception) { return ActionResult::failure($exception->getMessage()); }
        $this->db->beginTransaction();
        try {
            if (!$this->authorized($adminId)) { $this->db->rollBack(); return ActionResult::failure('Administrator authorization is required.'); }
            $statement = $this->db->prepare("UPDATE coids SET destination_set_version=destination_set_version+IF(status<>'inactive',1,0),status='inactive',is_masked=TRUE WHERE id=:id AND deleted_at IS NULL");
            $statement->execute(['id' => $coidId]);
            if ($statement->rowCount() !== 1) { $this->db->rollBack(); return ActionResult::failure('COID not found or already deactivated.'); }
            $this->audit->adminEvent($adminId, 'coid.superadmin_deactivated', 'coid', $coidId, $correlationId, $ip, $agent, ['reason' => $reason]);
            $this->db->commit();
            return ActionResult::success('COID was deactivated and removed from public view.');
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    private function authorized(int $id): bool
    {
        $statement = $this->db->prepare("SELECT id FROM admin_users WHERE id=:id AND role IN ('admin','superadmin') AND status='active' AND mfa_enabled_at IS NOT NULL FOR UPDATE");
        $statement->execute(['id' => $id]);
        return $statement->fetchColumn() !== false;
    }

    private function name(string $value, string $label): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 100) throw new InvalidArgumentException("Enter a valid {$label} name.");
        return $value;
    }

    private function optionalName(string $value): ?string
    {
        $value = trim($value);
        if (mb_strlen($value) > 100) throw new InvalidArgumentException('Enter a valid last name or suffix.');
        return $value === '' ? null : $value;
    }

    private function reason(string $value): string
    {
        $value = trim($value);
        if (mb_strlen($value) < 10 || mb_strlen($value) > 1000) throw new InvalidArgumentException('Enter an administrative reason of 10–1,000 characters.');
        return $value;
    }
}
