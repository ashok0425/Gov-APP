<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Category;
use Auth;
use Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class AttachmentController extends Controller
{
    public function index()
    {
        if (! Auth::user()->can('attachment:view')) {
            abort(403);
        }

        $attachments = Attachment::accessibleBy(Auth::user())
            ->when( !Auth::user()->can('do:anything'),function($query){
                if (Auth::user()->role!=1||Auth::user()->role!=2) {
                 $query->where('business_id',Auth::user()->business_id);
                }

            })->latest()->paginate(20);

        return view('attachment.index', compact('attachments'));
    }

    public function create()
    {
        if (! Auth::user()->can('attachment:create')) {
            abort(403);
        }

        return view('attachment.create');
    }

    public function store(Request $request)
    {
        if (! Auth::user()->can('attachment:create')) {
            abort(403);
        }

        $request->validate([
            'title' => 'required|max:255',
        ]);

        $attachment = new Attachment();
        $thumbnail = $request->file('thumbnail')?->store('uploads/attachment', 'public') ?? null;
        $attachment->title = $request->title;
        $attachment->slug = Str::slug($request->title).'-'.rand(1,10000000000);
        $attachment->attachment = $thumbnail;
        $attachment->business_id = auth()->user()->business_id;
        $attachment->user_id = auth()->id();
        $attachment->save();
        $notification = [
            'alert-type' => 'success',
            'message' => __('Attachment Added'),
        ];

        return redirect()->back()->with($notification);
    }

    public function edit(Attachment $attachment)
    {
        if (! Auth::user()->can('attachment:edit')) {
            abort(403);
        }

        $this->guardOwnership($attachment);

        return view('attachment.edit', compact('attachment'));
    }

    public function update(Request $request, Attachment $attachment)
    {
        if (! Auth::user()->can('attachment:edit')) {
            abort(403);
        }

        $this->guardOwnership($attachment);

        $request->validate([
            'title' => 'required|max:255',
        ]);

         $thumbnail = $request->file('thumbnail')?->store('uploads/attachment', 'public') ?? $attachment->attachment;
        $attachment->title = $request->title;
        $attachment->slug = Str::slug($request->title).'-'.rand(1,10000000000);
        $attachment->attachment = $thumbnail;
        $attachment->save();

        $notification = [
            'alert-type' => 'success',
            'message' => __('Attachment updated'),

        ];

        return redirect()->route('categories.index')->with($notification);
    }

    public function show(Category $category) {}

    /** A pinned employee may only touch attachments they uploaded. */
    protected function guardOwnership(Attachment $attachment)
    {
        if (! Attachment::accessibleBy(Auth::user())->where('id', $attachment->id)->exists()) {
            abort(403);
        }
    }

    public function destroy(Attachment $attachment) {
        if (! Auth::user()->can('attachment:delete')) {
            abort(403);
        }

        $this->guardOwnership($attachment);

        $attachment->delete();
        $notification = [
          'alert-type' => 'success',
          'message' => __('Attachment Deleted'),
      ];

      return redirect()->back()->with($notification);
    }
}
