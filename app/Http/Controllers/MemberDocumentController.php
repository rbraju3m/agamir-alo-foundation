<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\MemberDocument;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberDocumentController extends Controller
{
    public function store(Request $request, Member $member): RedirectResponse
    {
        $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $file = $request->file('file');

        DB::transaction(function () use ($request, $member, $file): void {
            $member->documents()->create([
                'title' => $request->string('title')->trim()->toString(),
                'path' => $file->store("members/{$member->id}/documents"),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            Audit::write('document_added', 'members', $member, $member->auditLabel(), null, ['document' => $request->string('title')->trim()->toString()]);
        });

        return back()->with('success', __('The document has been added.'));
    }

    public function show(Member $member, MemberDocument $document): StreamedResponse
    {
        abort_unless(Storage::exists($document->path), 404);
        $extension = pathinfo($document->path, PATHINFO_EXTENSION);

        return Storage::response($document->path, "member-{$member->member_no}-{$document->id}.{$extension}", [
            'Content-Type' => $document->mime, 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Removes the file too, because it can be a copy of an NID that should not be kept. */
    public function destroy(Member $member, MemberDocument $document): RedirectResponse
    {
        DB::transaction(function () use ($member, $document): void {
            $document->delete();
            Audit::write('document_deleted', 'members', $member, $member->auditLabel(), ['document' => $document->title]);
        });
        Storage::delete($document->path);

        return back()->with('success', __('The document has been deleted.'));
    }
}
