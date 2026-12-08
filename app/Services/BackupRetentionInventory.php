<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Read-only R1 assessment of an explicitly supplied inventory.
 * No disk, network, backup reader or cleanup operation is invoked.
 * Attestations are inputs, not evidence that actual backup copies were found.
 */
final class BackupRetentionInventory
{
    public const OPERATOR_TARGETS = ['rmarchiv-local','rmarchiv-second-root'];

    private function id(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/', $value) === 1;
    }

    private function validEpoch(mixed $value, int $asOf): bool
    {
        return is_int($value) && $value > 0 && $value <= $asOf;
    }

    /**
     * Assess an operator-supplied manifest, not the underlying storage.
     * Its independent target pin must be obtained from the operator's complete
     * target register, not reconstructed from the submitted manifest.
     */
    public function assessManifest(string $bytes,string $expectedSha,string $targetSha,int $now): array
    {
        if ($bytes==='' || strlen($bytes)>32*1024*1024
            || !preg_match('/\A[a-f0-9]{64}\z/',$expectedSha)
            || !preg_match('/\A[a-f0-9]{64}\z/',$targetSha)
            || !hash_equals($expectedSha,hash('sha256',$bytes))) {
            throw new InvalidArgumentException('Invalid independently pinned inventory.');
        }
        try {
            $manifest=json_decode($bytes,true,12,JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InvalidArgumentException('Invalid R1 inventory manifest.');
        }
        if (!is_array($manifest)
            || array_keys($manifest)!==['version','as_of','expected_targets','attestations','copies']
            || !in_array($manifest['version'],[1,2],true) || !is_int($manifest['as_of'])
            || $manifest['as_of']>$now || $manifest['as_of']<$now-300
            || !is_array($manifest['expected_targets']) || !array_is_list($manifest['expected_targets'])
            || $manifest['expected_targets']===[] || count($manifest['expected_targets'])>10000
            || !is_array($manifest['attestations']) || !is_array($manifest['copies'])) {
            throw new InvalidArgumentException('Invalid or stale R1 inventory manifest.');
        }
        $targets=$manifest['expected_targets'];
        foreach ($targets as $target) {
            if (!$this->id($target)) throw new InvalidArgumentException('Invalid R1 target.');
        }
        sort($targets,SORT_STRING);
        if (count(array_unique($targets))!==count($targets)
            || !hash_equals($targetSha,hash('sha256',implode("\n",$targets)."\n"))) {
            throw new InvalidArgumentException('Independent target coverage pin mismatch.');
        }
        if ($manifest['version']===1 && array_intersect($targets,self::OPERATOR_TARGETS)!==[]) {
            throw new InvalidArgumentException('Actual operator targets require R1 checksum evidence version 2.');
        }
        if ($manifest['version']===2 && $targets!==self::OPERATOR_TARGETS) {
            throw new InvalidArgumentException('R1 operator inventory must cover both approved hosts.');
        }
        $receipt = $manifest['version']===2
            ? $this->assessOperatorCopies($targets,$manifest['attestations'],$manifest['copies'],$manifest['as_of'])
            : $this->assess($targets,$manifest['attestations'],$manifest['copies'],$manifest['as_of']);
        return $receipt
            + ['manifest_sha256'=>$expectedSha,'target_list_sha256'=>$targetSha,'as_of'=>$manifest['as_of']];
    }

    private function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/',$value)===1;
    }

    private function assessOperatorCopies(array $targets,array $attestations,array $copies,int $asOf): array
    {
        if (!array_is_list($copies) || count($copies)>100000) {
            throw new InvalidArgumentException('Invalid operator copy evidence.');
        }
        $legacy = [];
        $verifiedTargets = [];
        $extra = ['checksum_mismatch'=>0,'unverified_checksum'=>0,'missing_deletion_receipt'=>0,'missing_present_backup'=>0];
        foreach ($copies as $row) {
            if (!is_array($row) || array_keys($row)!==[
                'id','target','created_at','encrypted','restricted_access','state','deleted_at','verified_at',
                'bytes','expected_sha256','observed_sha256','hash_verified_at','deletion_evidence_sha256'
            ] || !is_int($row['bytes']) || $row['bytes']<1 || !$this->sha($row['expected_sha256'])
                || ($row['observed_sha256']!==null && !$this->sha($row['observed_sha256']))
                || ($row['deletion_evidence_sha256']!==null && !$this->sha($row['deletion_evidence_sha256']))
                || !is_int($row['created_at']) || !$this->id($row['target'])
                || !in_array($row['state'],['present','deleted'],true)) {
                throw new InvalidArgumentException('Invalid R1 SHA-256 evidence.');
            }
            $hashTime = $row['hash_verified_at'];
            if (($hashTime===null)!==($row['observed_sha256']===null)
                || ($hashTime!==null && (!$this->validEpoch($hashTime,$asOf)
                    || $hashTime<$row['created_at']
                    || ($row['state']==='deleted' && (!is_int($row['deleted_at']) || $hashTime>$row['deleted_at']))))) {
                throw new InvalidArgumentException('Invalid checksum observation time.');
            }
            if ($row['state']==='present' && $row['deletion_evidence_sha256']!==null) {
                throw new InvalidArgumentException('Present copy cannot have deletion evidence.');
            }
            $matched = $row['observed_sha256']!==null && hash_equals($row['expected_sha256'],$row['observed_sha256']);
            if ($hashTime===null || ($row['state']==='present' && $hashTime<$asOf-86400)) $extra['unverified_checksum']++;
            elseif (!$matched) $extra['checksum_mismatch']++;
            if ($row['state']==='deleted' && $row['deletion_evidence_sha256']===null) $extra['missing_deletion_receipt']++;
            if ($row['state']==='present' && $matched && $hashTime!==null && $hashTime>=$asOf-86400
                && $row['created_at']>$asOf-30*86400 && $row['encrypted']===true && $row['restricted_access']===true) {
                $verifiedTargets[$row['target']] = true;
            }
            $legacy[] = array_slice($row,0,8,true);
        }
        $receipt = $this->assess($targets,$attestations,$legacy,$asOf);
        $extra['missing_present_backup'] = count(array_diff($targets,array_keys($verifiedTargets)));
        $receipt['violations'] += $extra;
        $receipt['declared_inventory_pass'] = array_sum($receipt['violations'])===0;
        $receipt['evidence_version'] = 2;
        return $receipt;
    }

    public function assess(array $expectedTargets, array $attestations, array $copies, int $asOf): array
    {
        $policy = config('privacy_recovery');
        if ($policy !== [
            'retention_days'=>30, 'encryption_required'=>true, 'restricted_access_required'=>true,
            'deletion_verification_required'=>true, 'activation_enabled'=>false,
        ] || $asOf <= 30*86400 || !array_is_list($expectedTargets) || $expectedTargets === []
            || !array_is_list($attestations) || !array_is_list($copies) || count($copies) > 100000) {
            throw new InvalidArgumentException('Invalid R1 assessment context.');
        }
        $targets = [];
        foreach ($expectedTargets as $target) {
            if (!$this->id($target) || isset($targets[$target])) throw new InvalidArgumentException('Invalid R1 target.');
            $targets[$target] = false;
        }
        $violations = ['coverage'=>0,'encryption'=>0,'access'=>0,'expired_present'=>0,'late_deletion'=>0,'unverified_deletion'=>0];
        $seen = [];
        foreach ($attestations as $row) {
            if (!is_array($row) || array_keys($row) !== ['target','complete','as_of']
                || !$this->id($row['target']) || !array_key_exists($row['target'], $targets) || isset($seen[$row['target']])
                || !is_bool($row['complete']) || $row['as_of'] !== $asOf) {
                throw new InvalidArgumentException('Invalid R1 target attestation.');
            }
            $seen[$row['target']] = true;
            $targets[$row['target']] = $row['complete'];
        }
        $violations['coverage'] = count(array_filter($targets, fn($complete) => !$complete));
        $seen = [];
        $present = 0;
        $deleted = 0;
        foreach ($copies as $row) {
            if (!is_array($row) || array_keys($row) !== ['id','target','created_at','encrypted','restricted_access','state','deleted_at','verified_at']
                || !$this->id($row['id']) || isset($seen[$row['id']]) || !$this->id($row['target'])
                || !array_key_exists($row['target'], $targets) || !$this->validEpoch($row['created_at'], $asOf)
                || !is_bool($row['encrypted']) || !is_bool($row['restricted_access'])
                || !in_array($row['state'], ['present','deleted'], true)) {
                throw new InvalidArgumentException('Invalid R1 copy inventory.');
            }
            $seen[$row['id']] = true;
            $deadline = $row['created_at'] + 30*86400;
            if (!$row['encrypted']) $violations['encryption']++;
            if (!$row['restricted_access']) $violations['access']++;
            if ($row['state'] === 'present') {
                if ($row['deleted_at'] !== null || $row['verified_at'] !== null) throw new InvalidArgumentException('Contradictory R1 copy state.');
                $present++;
                if ($asOf >= $deadline) $violations['expired_present']++;
            } else {
                if (!$this->validEpoch($row['deleted_at'], $asOf) || $row['deleted_at'] < $row['created_at']
                    || ($row['verified_at'] !== null && (!$this->validEpoch($row['verified_at'], $asOf) || $row['verified_at'] < $row['deleted_at']))) {
                    throw new InvalidArgumentException('Invalid R1 deletion evidence.');
                }
                $deleted++;
                if ($row['deleted_at'] > $deadline) $violations['late_deletion']++;
                if ($row['verified_at'] === null) $violations['unverified_deletion']++;
            }
        }
        return [
            'declared_targets'=>count($targets), 'present'=>$present, 'deleted'=>$deleted,
            'violations'=>$violations, 'declared_inventory_pass'=>array_sum($violations) === 0,
            'actual_inventory_verified'=>false, 'cleanup_authorized'=>false,
        ];
    }
}
