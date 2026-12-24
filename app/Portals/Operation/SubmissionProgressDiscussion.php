<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\DailyAccountOpening;
use App\Models\DailyAccountOpeningComment;
use App\Models\DailyStoreLaunch;
use App\Models\DailyStoreLaunchComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SubmissionProgressDiscussion
{
    public function respond(Request $request, DailyStoreLaunch|DailyAccountOpening $submission, AdminUser $author, string $side): JsonResponse
    {
        $closed = ['body' => '该需求已驳回，进度留言已关闭，请刷新页面。'];
        if (!$submission->canDiscussProgress()) {
            throw ValidationException::withMessages($closed);
        }
        if ($request->isMethod('post')) {
            $data = $request->validate(['body' => ['required', 'string', 'max:1000']], [
                'body.required' => '请填写进度留言。',
                'body.max' => '留言不能超过 1000 字。',
            ]);
            $body = trim($data['body']);
            if ($body === '') {
                throw ValidationException::withMessages(['body' => '请填写进度留言。']);
            }
            $submission->getConnection()->transaction(function () use ($submission, $author, $side, $body, $closed) {
                $current = $submission->newQuery()->lockForUpdate()->findOrFail($submission->getKey());
                if (!$current->canDiscussProgress()) {
                    throw ValidationException::withMessages($closed);
                }
                $current->comments()->create([
                    'author_id' => $author->getKey(),
                    'author_name' => $author->name ?: $author->username,
                    'side' => $side,
                    'body' => $body,
                ]);
            });
        }

        $beforeId = max(0, (int) $request->input('before_id', 0));
        $commentQuery = $submission->comments()->when($beforeId > 0, fn ($query) => $query->where('id', '<', $beforeId));
        $commentRows = $commentQuery->latest('id')->limit(51)->get();
        $hasMore = $commentRows->count() > 50;
        $comments = $commentRows->take(50)->reverse()->values()->map(fn (DailyStoreLaunchComment|DailyAccountOpeningComment $comment) => [
            'id' => $comment->getKey(),
            'name' => $comment->author_name,
            'role' => $comment->side === 'assistant' ? '助理' : '运营',
            'time' => $comment->created_at->timezone('Asia/Shanghai')->format('Y-m-d H:i'),
            'body' => $comment->body,
        ]);

        return response()->json(['comments' => $comments, 'has_more' => $hasMore])->header('Cache-Control', 'private, no-store');
    }
}
