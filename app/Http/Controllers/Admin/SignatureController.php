<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Each user's signature or stamp (a picture). Every paper a user makes (bills, quotations, delivery notes,
 * receipts, GRNs, lab tests ...) prints it in its signature box; without one the box stays empty.
 * Everyone can set their own (my-signature); the administrator can set anyone's (users/{id}/signature).
 */
class SignatureController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $this->person($request);

        return view('admin.signature', [
            'person' => $user,
            'mine' => $user->is($request->user()),
            'action' => $user->is($request->user()) ? route('signature.mine.update') : route('users.signature.update', ['id' => $user->id]),
            'remove' => $user->is($request->user()) ? route('signature.mine.destroy') : route('users.signature.destroy', ['id' => $user->id]),
            'toggle' => $user->is($request->user()) ? route('signature.mine.toggle') : route('users.signature.toggle', ['id' => $user->id]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->person($request);
        $request->validate([
            'signature' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.(int) floor(upload_limit() / 1024)],
        ]);
        $old = $user->signature_path;
        $path = $request->file('signature')->store('signatures', 'local');
        $user->forceFill(['signature_path' => $path])->save();
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        return back()->with('success', __('The signature was saved. It is printed on the papers made by :name.', ['name' => $user->name]));
    }

    /** Signature on or off: off leaves the signature and its label off every paper this person makes. */
    public function toggle(Request $request): RedirectResponse
    {
        $user = $this->person($request);
        // the second switch: delivery notes and GRNs
        if ($request->has('signature_on_delivery')) {
            $on = $request->boolean('signature_on_delivery');
            $user->forceFill(['signature_on_delivery' => $on])->save();

            return back()->with('success', $on
                ? __('Delivery notes and GRNs made by :name carry the signature and Received by.', ['name' => $user->name])
                : __('Delivery notes and GRNs made by :name carry no signature and no Received by.', ['name' => $user->name]));
        }
        $on = $request->boolean('signature_enabled');
        $user->forceFill(['signature_enabled' => $on])->save();

        return back()->with('success', $on
            ? __('Signature on: the papers made by :name carry the signature box.', ['name' => $user->name])
            : __('Signature off: the papers made by :name carry no signature and no signature label.', ['name' => $user->name]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $this->person($request);
        if ($user->signature_path) {
            Storage::disk('local')->delete($user->signature_path);
        }
        $user->forceFill(['signature_path' => null])->save();

        return back()->with('success', __('The signature was removed. The signature box of :name\'s papers stays empty.', ['name' => $user->name]));
    }

    /** The signature picture itself, for the page that shows it. */
    public function show(Request $request)
    {
        $user = $this->person($request);
        abort_unless($user->signature_path && Storage::disk('local')->exists($user->signature_path), 404);

        return response(Storage::disk('local')->get($user->signature_path), 200, [
            'Content-Type' => Storage::disk('local')->mimeType($user->signature_path) ?: 'image/png',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function person(Request $request): User
    {
        if ($request->route('id') === null) {
            return $request->user();
        }
        Gate::authorize('users.manage');

        return User::findOrFail($request->route('id'));
    }
}
