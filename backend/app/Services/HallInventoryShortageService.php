<?php
namespace App\Services;

use App\Models\Hall;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Authorized investigation and resolution of stocktake shortages. */
final class HallInventoryShortageService
{
    public function __construct(private readonly TenantAccess $access) {}

    public function propose(User $actor, string $companyId, string $hallId, string $stocktakeId,
        string $disposition, string $evidence, ?string $itemId = null, string $ownership = 'owned', ?string $recoveryReference = null): string
    {
        $this->authorizeManager($actor, $companyId, $hallId);
        $evidence = trim($evidence);
        if (! in_array($disposition, ['recovered', 'write_off'], true) || ! in_array($ownership, ['owned','borrowed'], true)
            || mb_strlen($evidence) < 10 || mb_strlen($evidence) > 3000
            || ($disposition === 'recovered' && mb_strlen(trim((string) $recoveryReference)) < 10)) {
            throw new InvalidArgumentException('Disposition and investigation evidence are required.');
        }
        return DB::transaction(function () use ($actor, $companyId, $hallId, $stocktakeId, $disposition, $evidence, $itemId, $ownership, $recoveryReference): string {
            $review = DB::table('hall_inventory_variance_review_acknowledgments')
                ->where('company_id', $companyId)->where('hall_id', $hallId)
                ->where('stocktake_id', $stocktakeId)->first();
            if (! $review) throw new ConflictHttpException('Independent variance review is required first.');
            if (DB::table('hall_inventory_shortage_investigations')->where('company_id', $companyId)
                ->where('stocktake_id', $stocktakeId)->where('ownership', $ownership)
                ->when($itemId !== null, fn ($q) => $q->where('item_id', $itemId))->exists()) {
                throw new ConflictHttpException('A shortage investigation already exists for this count.');
            }
            $line = DB::table('hall_inventory_stocktake_lines as l')
                ->join('hall_inventory_stocktake_book_snapshots as s', 's.stocktake_line_id', '=', 'l.id')
                ->where('l.company_id', $companyId)->where('l.hall_id', $hallId)
                ->where('l.stocktake_id', $stocktakeId)->where('l.ownership', $ownership)
                ->when($itemId !== null, fn ($q) => $q->where('l.item_id', $itemId))
                ->where('s.book_state', 'POSTED_BOOK_SNAPSHOT')
                ->orderBy('l.item_id')->first(['l.item_id','l.usable_count','s.book_usable','s.book_revision']);
            if (! $line) throw new ConflictHttpException('Trusted owned-count baseline is unavailable.');
            $shortage = (int) $line->book_usable - (int) $line->usable_count;
            if ($shortage <= 0) throw new ConflictHttpException('No physical shortage is recorded for this count.');
            $id = (string) Str::uuid();
            DB::table('hall_inventory_shortage_investigations')->insert([
                'id' => $id, 'company_id' => $companyId, 'hall_id' => $hallId,
                'item_id' => $line->item_id, 'stocktake_id' => $stocktakeId,
                'variance_review_id' => $review->id, 'ownership' => $ownership, 'recovery_reference' => $recoveryReference, 'book_quantity' => (int) $line->book_usable,
                'counted_quantity' => (int) $line->usable_count, 'shortage_quantity' => $shortage,
                'book_revision' => (int) $line->book_revision, 'disposition' => $disposition,
                'status' => 'pending', 'evidence' => $evidence,
                'proposed_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($actor, $companyId, 'hall_inventory.shortage_investigation_opened',
                $id, ['shortage' => $shortage, 'disposition' => $disposition]);
            return $id;
        });
    }

    public function approve(User $actor, string $companyId, string $investigationId, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Approval reason is required.');
        }
        return DB::transaction(function () use ($actor, $companyId, $investigationId, $reason): array {
            $row = DB::table('hall_inventory_shortage_investigations')->where('company_id', $companyId)
                ->where('id', $investigationId)->lockForUpdate()->first();
            if (! $row) throw new InvalidArgumentException('Shortage investigation not found.');
            $hall = Hall::query()->where('company_id', $companyId)->where('id', $row->hall_id)->first();
            if (! $hall || ! $this->access->canManageHallInventory($actor, $hall)
                || ! in_array(DB::table('company_memberships')->where('company_id', $companyId)->where('user_id', $actor->getKey())->value('role'), ['owner','admin'], true)) {
                throw new AuthorizationException('Independent owner/admin inventory authority required.');
            }
            if ((int) $row->proposed_by === (int) $actor->getKey()) {
                throw new AuthorizationException('The investigator cannot approve their own shortage.');
            }
            if ($row->status !== 'pending') throw new ConflictHttpException('Shortage investigation is already resolved.');
            $position = DB::table('hall_inventory_positions')->where('company_id', $companyId)
                ->where('hall_id', $row->hall_id)->where('item_id', $row->item_id)->lockForUpdate()->first();
            if (! $position) throw new ConflictHttpException('Posted stock position is unavailable.');
            if ((int) $position->revision !== (int) $row->book_revision) {
                throw new ConflictHttpException('Posted stock changed after the count; a new investigation is required.');
            }
            $movementId = null;
            if ($row->disposition === 'write_off' && $row->ownership !== 'owned') {
                throw new ConflictHttpException('Borrowed-custody shortage write-off is not released.');
            }
            if ($row->disposition === 'write_off') {
                if ((int) $position->owned_usable < (int) $row->shortage_quantity) {
                    throw new ConflictHttpException('Shortage exceeds current owned usable stock.');
                }
                $before = ['ownedUsable' => (int) $position->owned_usable, 'revision' => (int) $position->revision];
                $after = ['ownedUsable' => (int) $position->owned_usable - (int) $row->shortage_quantity,
                    'revision' => (int) $position->revision + 1];
                DB::table('hall_inventory_positions')->where('id', $position->id)->update([
                    'owned_usable' => $after['ownedUsable'], 'revision' => $after['revision'],
                    'updated_at' => now(),
                ]);
                $movementId = (string) Str::uuid();
                DB::table('hall_inventory_movement_events')->insert([
                    'id' => $movementId, 'company_id' => $companyId, 'hall_id' => $row->hall_id,
                    'item_id' => $row->item_id, 'position_id' => $position->id,
                    'event_kind' => 'shortage_writeoff', 'quantity' => (int) $row->shortage_quantity,
                    'revision_before' => (int) $position->revision, 'revision_after' => $after['revision'],
                    'request_fingerprint' => hash('sha256', 'shortage|'.$investigationId),
                    'reason' => $reason, 'before_values' => json_encode($before, JSON_THROW_ON_ERROR),
                    'after_values' => json_encode($after, JSON_THROW_ON_ERROR),
                    'actor_id' => $actor->getKey(), 'created_at' => now(),
                ]);
            }
            DB::table('hall_inventory_shortage_investigations')->where('id', $investigationId)->update([
                'status' => 'approved', 'approved_by' => $actor->getKey(), 'approved_at' => now(),
                'movement_id' => $movementId, 'updated_at' => now(),
            ]);
            $this->audit($actor, $companyId, 'hall_inventory.shortage_resolved', $investigationId,
                ['disposition' => $row->disposition, 'shortage' => (int) $row->shortage_quantity,
                    'movementId' => $movementId, 'reason' => $reason]);
            return ['movementId' => $movementId, 'disposition' => $row->disposition];
        });
    }


    public function list(User $actor, string $companyId, string $hallId): array
    {
        $this->authorizeManager($actor, $companyId, $hallId);
        return DB::table('hall_inventory_shortage_investigations as i')
            ->join('hall_inventory_items as it', function ($j): void {
                $j->on('it.company_id','=','i.company_id')->on('it.hall_id','=','i.hall_id')->on('it.id','=','i.item_id');
            })->where('i.company_id',$companyId)->where('i.hall_id',$hallId)
            ->orderByDesc('i.created_at')->get(['i.id','i.item_id','it.name','i.ownership',
                'i.book_quantity','i.counted_quantity','i.shortage_quantity','i.disposition',
                'i.status','i.evidence','i.movement_id','i.proposed_by','i.approved_by'])
            ->map(fn ($r) => (array) $r)->all();
    }

    public function reject(User $actor, string $companyId, string $investigationId, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Rejection reason is required.');
        }
        DB::transaction(function () use ($actor, $companyId, $investigationId, $reason): void {
            $row = DB::table('hall_inventory_shortage_investigations')->where('company_id',$companyId)
                ->where('id',$investigationId)->lockForUpdate()->first();
            if (! $row) throw new InvalidArgumentException('Shortage investigation not found.');
            $hall = Hall::query()->where('company_id',$companyId)->where('id',$row->hall_id)->first();
            if (! $hall || ! $this->access->canManageHallInventory($actor,$hall)
                || ! in_array(DB::table('company_memberships')->where('company_id',$companyId)
                    ->where('user_id',$actor->getKey())->value('role'), ['owner','admin'], true)) {
                throw new AuthorizationException('Independent owner/admin inventory authority required.');
            }
            if ((int) $row->proposed_by === (int) $actor->getKey()) throw new AuthorizationException('The investigator cannot reject their own shortage.');
            if ($row->status !== 'pending') throw new ConflictHttpException('Shortage investigation is already resolved.');
            DB::table('hall_inventory_shortage_investigations')->where('id',$investigationId)->update([
                'status'=>'rejected','approved_by'=>$actor->getKey(),'approved_at'=>now(),
                'decision_reason'=>$reason,'updated_at'=>now(),
            ]);
            $this->audit($actor,$companyId,'hall_inventory.shortage_rejected',$investigationId,['reason'=>$reason]);
        });
    }

    private function authorizeManager(User $actor, string $companyId, string $hallId): void
    {
        $hall = Hall::query()->where('company_id', $companyId)->where('id', $hallId)->first();
        if (! $hall || ! $this->access->canManageHallInventory($actor, $hall)) {
            throw new AuthorizationException('Inventory management authority required.');
        }
    }

    private function audit(User $actor, string $companyId, string $action, string $id, array $after): void
    {
        DB::table('audit_events')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $companyId,
            'actor_id' => $actor->getKey(), 'action' => $action,
            'entity_type' => 'hall_inventory_shortage_investigation', 'entity_id' => $id,
            'before_values' => null, 'after_values' => json_encode($after, JSON_THROW_ON_ERROR),
            'context' => json_encode(['source' => 'authorized_shortage_workflow'], JSON_THROW_ON_ERROR),
        ]);
    }
}
