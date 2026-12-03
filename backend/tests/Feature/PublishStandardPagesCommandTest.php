<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Hall;
use App\Models\User;
use App\Services\SitePagePublishingService;
use App\Services\SiteWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublishStandardPagesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_website_publication_does_not_reuse_another_websites_published_slug(): void
    {
        $company=Company::create(['name'=>'Publication binding','slug'=>'publication-binding']);
        $owner=User::create(['name'=>'Owner','email'=>'publication-binding@example.test','password'=>'test-only']);
        $owner->markEmailAsVerified();
        CompanyMembership::create(['company_id'=>$company->id,'user_id'=>$owner->id,'role'=>'owner']);
        Hall::create(['company_id'=>$company->id,'name'=>'Published Hall','slug'=>'published-hall','capacity'=>100]);
        $first=(string)Str::uuid();$target=(string)Str::uuid();
        foreach([$first,$target] as $id){
            DB::table('websites')->insert(['id'=>$id,'company_id'=>$company->id,'name'=>'Website '.$id,'is_active'=>true]);
        }
        $this->be($owner);
        $page=(string)Str::uuid();
        app(SiteWorkspaceService::class)->createPage($owner,$company->id,$first,$page,'/halls',
            'First website halls','Create original website page');
        $draft=(int)DB::table('site_pages')->where('id',$page)->value('draft_revision');
        $publisher=app(SitePagePublishingService::class);
        $revision=$publisher->saveDraft($owner,$company->id,$page,['sections'=>[[
            'id'=>'original_halls','type'=>'text','data'=>['title'=>'Original halls','body'=>'Keep this publication'],
        ]]],$draft,'Publish original website content');
        $publisher->publish($owner,$company->id,$page,$revision,'Approve original website');
        $published=DB::table('site_pages')->where('id',$page)->value('published_revision_id');

        $this->artisan('venuedesk:publish-standard-pages',[
            '--owner'=>$owner->email,'--website'=>$target,
        ])->assertSuccessful();

        $this->assertSame(8,DB::table('site_pages')->where('website_id',$target)
            ->whereNotNull('published_revision_id')->count());
        $targetHalls=DB::table('site_pages')->where('website_id',$target)->where('slug','/halls')->first();
        $this->assertNotNull($targetHalls);
        $this->assertNotSame($page,$targetHalls->id);
        $this->assertNotNull($targetHalls->published_revision_id);
        $this->assertSame($published,DB::table('site_pages')->where('id',$page)->value('published_revision_id'));
        $this->assertSame(1,DB::table('site_pages')->where('website_id',$first)->count());
    }
}
