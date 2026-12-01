<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\CentralSupportReplyInboxReader;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** Private owner/admin support inbox, local-only. No vendor polling on render. */
final class SupportInbox extends Page
{
    protected static string | \UnitEnum | null $navigationGroup = 'Settings & support';
    protected string $view = 'filament.pages.support-inbox';
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedEnvelope;
    protected static ?string $navigationLabel = 'HAFZATECH Support';
    protected static ?string $slug = 'hafzatech-support';

    #[Url(as: 'company')]
    public ?string $companyId = null;
    #[Locked]
    public array $messages = [];
    #[Locked]
    public array $requests = [];
    #[Locked]
    public ?string $olderRequestTime = null;
    #[Locked]
    public ?string $olderRequestId = null;
    #[Locked]
    public bool $hasOlderRequests = false;
    #[Locked]
    public int $unread = 0;
    #[Locked]
    public ?int $olderBeforeEvent = null;
    #[Locked]
    public bool $hasOlderMessages = false;
    #[Locked]
    public bool $unreadOnly = false;

    public string $newSubject = '';
    public string $newMessage = '';

    #[Locked]
    public ?string $composeResult = null;

    private static function allowedCompanies(User $actor):array
    {
        if(!DB::table('users')->where('id',$actor->getKey())
            ->where('is_active',true)->whereNotNull('email_verified_at')->exists())return [];
        return DB::table('company_memberships as m')
            ->join('companies as c','c.id','=','m.company_id')
            ->join('central_installation_activation as a','a.company_id','=','c.id')
            ->where('m.user_id',$actor->getKey())
            ->where('m.is_active',true)->where('c.is_active',true)
            ->where('a.status','registered_pending_license')
            ->whereIn('m.role',['owner','admin'])
            ->orderBy('c.name')->pluck('c.name','c.id')->all();
    }

    public static function canAccess():bool
    {
        $actor=Filament::auth()->user();
        return $actor instanceof User && self::allowedCompanies($actor)!==[];
    }

    public function companyOptions():array
    {
        $actor=Filament::auth()->user();
        return $actor instanceof User ? self::allowedCompanies($actor) : [];
    }

    public function mount():void
    {
        abort_unless(self::canAccess(),403);
        $options=$this->companyOptions();
        $requested=$this->companyId??request()->query('company');
        abort_unless($requested===null||(is_string($requested)&&array_key_exists($requested,$options)),403);
        $this->companyId=$requested??array_key_first($options);
        $this->refreshMessages();
    }

    public function hydrate():void
    {
        abort_unless(self::canAccess() && $this->companyId!==null &&
            array_key_exists($this->companyId,$this->companyOptions()),403);
        $this->refreshMessages();
    }

    public function updatedCompanyId():void
    {
        $this->olderRequestTime=null;
        $this->olderRequestId=null;
        $this->olderBeforeEvent=null;
        $this->refreshMessages();
    }

    public function refreshMessages():void
    {
        $actor=Filament::auth()->user();
        abort_unless($actor instanceof User && self::canAccess() &&
            $this->companyId!==null &&
            array_key_exists($this->companyId,$this->companyOptions()),403);
        $reader=app(CentralSupportReplyInboxReader::class);
        $rows=$reader->list($actor,$this->companyId,26,$this->olderBeforeEvent,$this->unreadOnly);
        $this->hasOlderMessages=count($rows)>25;
        $this->messages=array_slice($rows,0,25);
        $this->unread=$reader->unreadCount($actor,$this->companyId);
        $requestRows=app(\App\Services\CentralSupportOutboxReader::class)
            ->list($actor,$this->companyId,21,$this->olderRequestTime,$this->olderRequestId);
        $this->hasOlderRequests=count($requestRows)>20;
        $this->requests=array_slice($requestRows,0,20);
    }

    public function loadOlderRequests():void
    {
        if(!$this->hasOlderRequests || $this->requests===[])return;
        $last=end($this->requests);
        $this->olderRequestTime=(string)$last['created_at'];
        $this->olderRequestId=(string)$last['id'];
        $this->refreshMessages();
    }

    public function showRecentRequests():void
    {
        $this->olderRequestTime=null;
        $this->olderRequestId=null;
        $this->refreshMessages();
    }

    public function toggleUnreadOnly():void
    {
        // Action operates on server-controlled state. Hydration and refresh
        // both enforce the latest authenticated company membership.
        $this->unreadOnly=!$this->unreadOnly;
        $this->olderBeforeEvent=null;
        $this->refreshMessages();
    }

    public function loadOlderReplies():void
    {
        // Hydration refreshes the current scoped page before this action.
        // A forged/expired cursor cannot escape the reader's company filter.
        if(!$this->hasOlderMessages || $this->messages===[])return;
        $last=end($this->messages);
        $cursor=(int)($last['vendor_event_id']??0);
        abort_unless($cursor>0,422);
        $this->olderBeforeEvent=$cursor;
        $this->refreshMessages();
    }

    public function showRecentReplies():void
    {
        $this->olderBeforeEvent=null;
        $this->refreshMessages();
    }

    /**
     * One explicit owner/admin support ticket creation. No venue booking,
     * guest, finance or private customer records are silently attached.
     */
    public function submitTicket():void
    {
        $actor=Filament::auth()->user();
        abort_unless($actor instanceof User && self::canAccess() &&
            $this->companyId!==null &&
            array_key_exists($this->companyId,$this->companyOptions()),403);
        abort_unless(config('central_control.support_enabled')===true,403);
        $this->newSubject=trim($this->newSubject);
        $this->newMessage=trim($this->newMessage);
        $this->validate([
            'newSubject'=>'required|string|min:4|max:160',
            'newMessage'=>'required|string|min:3|max:4000',
        ]);
        try {
            app(\App\Services\CentralSupportOutboxService::class)->queue(
                $actor,$this->companyId,(string)\Illuminate\Support\Str::uuid(),
                trim($this->newSubject),trim($this->newMessage)
            );
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            abort(403);
        }
        $this->newSubject='';
        $this->newMessage='';
        $this->composeResult='Support request queued for protected HAFZATECH delivery.';
        $this->refreshMessages();
    }

    public function markMessageRead(string $messageId):void
    {
        $actor=Filament::auth()->user();
        abort_unless($actor instanceof User && self::canAccess() &&
            $this->companyId!==null &&
            array_key_exists($this->companyId,$this->companyOptions()),403);
        try {
            app(CentralSupportReplyInboxReader::class)
                ->markRead($actor,$this->companyId,$messageId);
        }catch(\Illuminate\Auth\Access\AuthorizationException){abort(403);}
        catch(\InvalidArgumentException){abort(422);}
        $this->refreshMessages();
    }
}
