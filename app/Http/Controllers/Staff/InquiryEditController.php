<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryForm;
use App\Http\Requests\Staff\UpdateInquiryRequest;
use App\Models\Inquiry;
use App\Services\InquiryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Changing an inquiry's details, for its lead owner and its sales person. */
class InquiryEditController extends Controller
{
    public function edit(Inquiry $inquiry, InquiryService $inquiries): Response
    {
        Gate::authorize('edit', $inquiry);

        return Inertia::render('staff/edit-inquiry', [
            ...InquiryForm::options($inquiry),
            'inquiry' => [...InquiryForm::values($inquiry), 'version' => $inquiries->version($inquiry)],
            'back' => $this->page($inquiry),
        ]);
    }

    public function update(UpdateInquiryRequest $request, Inquiry $inquiry, InquiryService $inquiries): RedirectResponse
    {
        $inquiries->update($inquiry, $request->user(), $request->details());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is updated."]);

        return redirect()->to($this->page($inquiry));
    }

    private function page(Inquiry $inquiry): string
    {
        return Gate::allows(Permission::LeadsClaim->value)
            ? route('marketing.inquiries.show', $inquiry, absolute: false)
            : route('sales.inquiries.show', $inquiry, absolute: false);
    }
}
