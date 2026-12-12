<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The game row is already write-locked by UPDATE. Register transitions
        // take the same lock, including when the feature flag is disabled.
        // Keep this database-side so bulk updates cannot bypass revocation.
        DB::unprepared(<<<'SQL'
CREATE TRIGGER lost_search_revoke_on_game_visibility
AFTER UPDATE ON games FOR EACH ROW
BEGIN
    DECLARE latest_revision INT UNSIGNED DEFAULT NULL;
    DECLARE latest_state VARCHAR(16) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET latest_revision = NULL;

    IF NEW.deleted_at IS NOT NULL
       OR NOT (NEW.is_banned <=> 0)
       OR NOT (NEW.internal_qa <=> 0)
       OR NOT (NEW.nsfw <=> 0) THEN
        SELECT revision, state INTO latest_revision, latest_state
        FROM lost_game_search_events
        WHERE game_id = NEW.id
        ORDER BY revision DESC
        LIMIT 1 FOR UPDATE;

        IF latest_revision IS NOT NULL
           AND latest_state IN ('pending', 'searching', 'recovered') THEN
            INSERT INTO lost_game_search_events (game_id, revision, state, actor_id, created_at)
            VALUES (NEW.id, latest_revision + 1, 'withdrawn', NULL, CURRENT_TIMESTAMP);
        END IF;
    END IF;
END
SQL);
    }

    public function down(): void
    {
        // Retain the revocation barrier and history on code rollback.
    }
};
