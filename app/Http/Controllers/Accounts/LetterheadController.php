<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\InvoiceSetting;
use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * सुपर एडमिन — लेटरहेड सेटिङ, as in the reference's Documents and Document
 * writing pages: the open office's name, address, contact, email, footer,
 * logo and designed letterhead image, set on the page by the super admin
 * alone. The name, address, contacts and logo are the office's business
 * details (the bills use them too); the footer and image are the office's.
 */
class LetterheadController extends Controller
{
    public function update(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
        $office = Office::find(Office::currentId());
        abort_unless($office, 404);
        $data = $request->validate([
            'organization' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'footer' => 'nullable|string|max:500',
            'logo' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:800',
            'header_image' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:800',
        ], [
            'logo.max' => 'तस्बिर ८०० KB भित्र राख्नुहोस्। / Keep images under 800 KB.',
            'header_image.max' => 'तस्बिर ८०० KB भित्र राख्नुहोस्। / Keep images under 800 KB.',
        ]);

        $settings = InvoiceSetting::current();
        if (! $settings->exists) {
            $settings = InvoiceSetting::firstOrNew(['office_id' => $office->id]);
        }
        $settings->fill(['business_name' => $data['organization'] ?? null, 'address' => $data['address'] ?? null, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null]);
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            if ($settings->logo && Storage::disk('public')->exists($settings->logo)) {
                Storage::disk('public')->delete($settings->logo);
            }
            $settings->logo = $request->file('logo')?->store('uploads', 'public');
        }
        $settings->save();
        InvoiceSetting::forget();

        if ($request->hasFile('header_image') || $request->boolean('remove_header_image')) {
            if ($office->letterhead_image && Storage::disk('public')->exists($office->letterhead_image)) {
                Storage::disk('public')->delete($office->letterhead_image);
            }
            $office->letterhead_image = $request->file('header_image')?->store('uploads', 'public');
        }
        $office->letterhead_footer = $data['footer'] ?? null;
        $office->save();

        return back()->with(['alert-type' => 'success', 'message' => 'लेटरहेड सेटिङ सुरक्षित भयो। / Letterhead settings saved.']);
    }
}
