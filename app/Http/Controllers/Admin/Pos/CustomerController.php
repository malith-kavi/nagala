<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\PosCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->query('search');

        $customers = PosCustomer::query()
            ->withCount(['bills' => fn ($q) => $q->notVoid()])
            ->withSum(['bills as spent' => fn ($q) => $q->notVoid()], 'total')
            ->withMax(['bills as last_bill_at' => fn ($q) => $q->notVoid()], 'created_at')
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('id_number', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // Stays are matched on phone or email (see PosCustomer::bookings()): a small count per row on the page.
        $customers->getCollection()->transform(function (PosCustomer $c) {
            $stays = $c->bookings()->whereIn('status', [Booking::STATUS_CONFIRMED, Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT]);
            $c->setAttribute('stays_count', (clone $stays)->count());
            $c->setAttribute('in_house', (clone $stays)->where('status', Booking::STATUS_CHECKED_IN)->exists());
            $c->setAttribute('spent', (int) $c->spent);

            return $c;
        });

        return Inertia::render('Admin/Pos/Customers/Index', [
            'customers' => $customers,
            'filters' => ['search' => $search],
            'totals' => [
                'customers' => PosCustomer::count(),
                'new_this_month' => PosCustomer::where('created_at', '>=', now()->startOfMonth())->count(),
            ],
        ]);
    }

    /** Also answers the sale screen's quick-add with JSON, so the cart isn't lost. */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $customer = PosCustomer::create($this->validated($request));

        if ($request->wantsJson()) {
            return response()->json($customer->only('id', 'name', 'phone', 'email'), 201);
        }

        return redirect()->route('admin.pos.customers.show', $customer)->with('success', 'Customer added.');
    }

    public function show(PosCustomer $customer): Response
    {
        $bookings = $customer->bookings()
            ->with('cottage:id,name')
            ->orderByDesc('check_in')
            ->limit(50)
            ->get(['id', 'reference', 'cottage_id', 'check_in', 'check_out', 'guests', 'status', 'total_price', 'source']);
        $stayed = $bookings->whereIn('status', [Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT]);

        return Inertia::render('Admin/Pos/Customers/Show', [
            'customer' => $customer,
            'bookings' => $bookings,
            'bills' => $customer->bills()->with('booking:id,reference')->latest('id')->paginate(15),
            'stats' => [
                'spent' => (int) $customer->bills()->notVoid()->sum('total'),
                'bills' => $customer->bills()->notVoid()->count(),
                'stays' => $stayed->count(),
                'nights' => $stayed->sum('nights'),
                'upcoming' => $bookings->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED])
                    ->filter(fn ($b) => $b->check_out->toDateString() > today()->toDateString())->count(),
            ],
        ]);
    }

    public function update(Request $request, PosCustomer $customer): RedirectResponse
    {
        $customer->update($this->validated($request));

        return redirect()->route('admin.pos.customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function destroy(PosCustomer $customer): RedirectResponse
    {
        // Their bills stay, without the customer's name.
        $customer->delete();

        return redirect()->route('admin.pos.customers.index')->with('success', 'Customer deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'id_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
