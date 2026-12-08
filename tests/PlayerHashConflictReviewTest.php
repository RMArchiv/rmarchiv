<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerHashConflictReview;
use PHPUnit\Framework\TestCase;

final class PlayerHashConflictReviewTest extends TestCase
{
    public function test_duplicate_groups_distinguish_id_conflicts_from_digest_matches(): void
    {
        $a = sha1('a');
        $b = sha1('b');
        $c = sha1('c');
        $row = fn ($key,$id,$hash) => (object)['orig_filename'=>$key,'file_hash_id'=>$id,'filehash'=>$hash];
        $relations = [
            $row('one',1,$b),$row('one',2,$a),
            $row('multiple',3,$a),$row('multiple',4,$a),
            $row('none',5,$b),$row('none',6,null),
            $row('absent',7,$a),$row('absent',8,$c),
            $row('same-id',9,$a),$row('same-id',9,$a),
            $row('single',10,$a),
        ];
        $manifest = ['one'=>$a,'multiple'=>$a,'none'=>$a,'same-id'=>$a,'other'=>$b];
        $review = (new PlayerHashConflictReview())->compare($relations,$manifest);
        $this->assertSame(5,$review['duplicate_groups']);
        $this->assertSame(5,$review['duplicate_rows']);
        $this->assertSame(4,$review['conflicting_id_groups']);
        $this->assertSame(2,$review['conflicting_digest_groups']);
        $this->assertSame(1,$review['groups_without_canonical_key']);
        $this->assertSame(3,$review['groups_with_canonical_key']);
        $this->assertSame(1,$review['groups_one_matching_id']);
        $this->assertSame(1,$review['groups_multiple_matching_ids']);
        $this->assertSame(1,$review['groups_no_matching_id']);
        $this->assertSame(3,$review['matching_rows']);
        $this->assertSame(2,$review['different_rows']);
        $this->assertSame(1,$review['invalid_rows']);
        $this->assertSame(2,$review['different_rows_matching_other_member']);
        $this->assertSame(1,$review['first_relation_matches']);
        $this->assertSame(2,$review['last_relation_matches']);
    }
}
