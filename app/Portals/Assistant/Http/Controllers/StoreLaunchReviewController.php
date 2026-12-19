<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\DailyStoreLaunch;
use App\Portals\Operation\SubmissionProgressDiscussion;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\DailyReportDepartmentScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class StoreLaunchReviewController extends Controller
{
    public function __construct(private readonly PortalEntryController $portalEntries, private readonly AssistantPortalAuthorizationService $authorization, private readonly AssistantStoreOwnerService $storeOwners, private readonly DailyReportDepartmentScopeService $departmentScopes) {}

    public function index(Request $request): Response|View
    {
        $context=$this->context($request); if($context instanceof Response)return $context;
        $filters=$request->validate(['operation_department_ids'=>['nullable','array'],'operation_department_ids.*'=>['integer','distinct'],'status'=>['nullable','in:pending,processing,processed,rejected'],'operator'=>['nullable','string','max:100'],'per_page'=>['nullable','integer','in:20,50,100']]);
        $query=DailyStoreLaunch::with('latestComment')->withCount('comments'); $all=$this->storeOwners->boundBusinessDepartments(); $visible=null;
        $visible=$this->departmentScopes->visibleIdsForReview($context['user']);if($visible!==null){$visible===[]?$query->whereRaw('1=0'):$query->whereIn('operation_department_id',$visible);}
        $departments=$visible===null?$all:$all->whereIn('id',$visible)->values();
        $query->when($filters['operation_department_ids']??[],fn($q,$ids)=>$q->whereIn('operation_department_id',$ids))->when($filters['status']??null,fn($q,$v)=>$q->where('status',$v))->when($filters['operator']??null,fn($q,$v)=>$q->where('operator_name','like','%'.$v.'%'));
        return view('portals.assistant.daily-submissions.store-launch',['portal'=>$context['portal']->loadMissing('menus'),'user'=>$context['user'],'filters'=>$filters,'departments'=>$departments,'submissions'=>$query->orderByRaw("CASE WHEN status IN ('pending', 'processing') THEN 0 ELSE 1 END")->latest('id')->paginate((int)($filters['per_page']??20))->withQueryString()]);
    }

    public function comments(Request $request, DailyStoreLaunch $submission, SubmissionProgressDiscussion $discussion): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $visible = $this->departmentScopes->visibleIdsForReview($context['user']);
        abort_unless($visible === null || in_array((int) $submission->operation_department_id, $visible, true), 403);

        return $discussion->respond($request, $submission, $context['user'], 'assistant');
    }

    public function markProcessing(Request $request, DailyStoreLaunch $submission): RedirectResponse
    {
        $context=$this->context($request); if($context instanceof Response) abort($context->getStatusCode());
        $visible=$this->departmentScopes->visibleIdsForReview($context['user']); if($visible!==null) abort_unless(in_array((int)$submission->operation_department_id,$visible,true),403);
        $user = $context['user'];
        $updated = $submission->newQuery()
            ->whereKey($submission->getKey())
            ->where('status', DailyStoreLaunch::STATUS_PENDING)
            ->update([
                'status' => DailyStoreLaunch::STATUS_PROCESSING,
                'processed_by' => (int) $user->getKey(),
                'processed_by_name' => (string) ($user->name ?: $user->username),
            ]);
        abort_unless($updated === 1, 422, '该下店需求已开始处理或已完成，请刷新页面查看最新状态。');

        return back()->with('success', '下店需求已标记为处理中。');
    }

    public function process(Request $request, DailyStoreLaunch $submission): RedirectResponse
    {
        $context=$this->context($request); if($context instanceof Response)abort($context->getStatusCode());
        $visible=$this->departmentScopes->visibleIdsForReview($context['user']);if($visible!==null)abort_unless(in_array((int)$submission->operation_department_id,$visible,true),403);
        abort_unless(in_array($submission->status, [DailyStoreLaunch::STATUS_PENDING, DailyStoreLaunch::STATUS_PROCESSING], true), 422, '该下店需求已经处理，请刷新页面查看最新状态。');
        $data=$request->validate(['decision'=>['nullable','in:processed,rejected'],'response_text'=>['required','string','max:5000']],['response_text.required'=>'请填写处理结果或驳回原因。']);
        $status=($data['decision']??DailyStoreLaunch::STATUS_PROCESSED)===DailyStoreLaunch::STATUS_REJECTED?DailyStoreLaunch::STATUS_REJECTED:DailyStoreLaunch::STATUS_PROCESSED;
        $submission->update(['status'=>$status,'response_text'=>trim($data['response_text']),'processed_by'=>$context['user']->id,'processed_by_name'=>$context['user']->name?:$context['user']->username,'processed_at'=>now()]);
        return back()->with('success',$status===DailyStoreLaunch::STATUS_REJECTED?'下店需求已驳回。':'下店需求已回复并标记为已处理。');
    }

    private function context(Request $request): array|Response
    {
        $context=$this->portalEntries->portalContext($request);if($context instanceof Response)return $context;
        $this->authorization->assertAssistantPortal($context['portal']);abort_unless($this->authorization->isAssistantDepartmentMember($context['user']),403);return $context;
    }
}
