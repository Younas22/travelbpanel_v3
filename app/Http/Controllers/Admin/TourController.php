<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tour;
use App\Models\TourPackageType;
use App\Models\TourInclusion;
use App\Models\TourExclusion;
use App\Models\TourImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TourController extends Controller
{
    private function isAgent(): bool
    {
        return auth()->check() && auth()->user()->user_type === 'agent';
    }

    public function index(Request $request)
    {
        $search      = $request->input('search');
        $status      = $request->input('status');
        $packageType = $request->input('package_type');

        $query = Tour::with(['images', 'location']);

        if ($this->isAgent()) {
            $query->where('agent_id', auth()->id());
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereIn('loaction', function ($query) use ($search) {
                        $query->select('id')
                            ->from('locations')
                            ->where('city', 'like', "%{$search}%")
                            ->orWhere('country', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($packageType) {
            $query->where('packege_type', $packageType);
        }

        $packages      = $query->latest()->paginate(20);
        $packageTypes  = TourPackageType::where('status', '1')->get();
        $allInclusions = TourInclusion::all()->keyBy('id');
        $allExclusions = TourExclusion::all()->keyBy('id');
        $airports      = DB::table('flights_airports')->get()->keyBy('id');

        if ($this->isAgent()) {
            return view('agent.tours.index', compact('packages'));
        }

        $stats = [
            'total'    => Tour::count(),
            'active'   => Tour::where('status', '1')->count(),
            'inactive' => Tour::where('status', '0')->count(),
            'featured' => Tour::where('featured', '1')->count(),
            'pending'  => Tour::where('approval_status', 'pending')->count(),
        ];

        return view('admin.tours.packages.index', compact(
            'packages', 'packageTypes', 'stats', 'search', 'status',
            'packageType', 'allInclusions', 'allExclusions', 'airports'
        ));
    }

    private const MAX_IMAGES = 10;

    /** Fixed Date (existing schedule) or Open Date (daily available) fields. */
    private function availabilityRules(): array
    {
        return [
            'availability_type'       => 'required|in:fixed,open',
            'availability_start_date' => 'nullable|date',
            'availability_end_date'   => 'nullable|date|after_or_equal:availability_start_date',
            'available_days'          => 'required_if:availability_type,open|array',
            'available_days.*'        => 'integer|between:1,7',
            'departure_time'          => 'nullable|array|max:10',
            'departure_time.*'        => ['nullable', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'],
            'daily_capacity'          => 'nullable|integer|min:1',
            'min_participants'        => 'nullable|integer|min:1' . (request('daily_capacity') ? '|lte:daily_capacity' : ''),
        ];
    }

    /**
     * Normalise the availability fields. Switching a tour to Open Date never
     * clears its fixed schedule (checkin / checkout stay as saved), so it can be
     * switched back; the open fields are kept as well.
     */
    private function applyAvailability(array &$validated): void
    {
        if ($validated['availability_type'] === 'open') {
            $validated['available_days'] = array_values(array_unique(array_map('intval', $validated['available_days'] ?? [])));
            sort($validated['available_days']);
            $times = array_values(array_unique(array_filter($validated['departure_time'] ?? [])));
            sort($times);
            $validated['departure_time'] = $times ?: null;
            foreach (['checkin_date', 'checkout_date'] as $k) {
                if (empty($validated[$k])) unset($validated[$k]);
            }
        } else {
            // fixed: leave the saved open settings alone, only the type changes
            foreach (['availability_start_date', 'availability_end_date', 'available_days', 'departure_time', 'daily_capacity', 'min_participants'] as $k) {
                unset($validated[$k]);
            }
        }
    }

    /** Location dropdown (Select2): 10 per page, filtered by the typed keyword, more on scroll. */
    public function locations(Request $request)
    {
        $q    = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $per  = 10;

        $rows = \App\Models\Location::query()->select('id', 'city', 'country')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('city', 'like', "%{$q}%")->orWhere('country', 'like', "%{$q}%")))
            ->when($q !== '', fn ($w) => $w->orderByRaw('city LIKE ? DESC', ["{$q}%"]))
            ->orderBy('city')
            ->skip(($page - 1) * $per)->take($per + 1)->get();

        return response()->json([
            'results'    => $rows->take($per)->map(fn ($l) => ['id' => $l->id, 'text' => $l->city . ', ' . $l->country])->values(),
            'pagination' => ['more' => $rows->count() > $per],
        ]);
    }

    /** Description / Policy per language; the default language also fills the desc / policy columns. */
    private function mergeDefaultTranslation(Request $request): void
    {
        $tr = $request->input('translations');
        if (!is_array($tr)) return;

        $default = \App\Models\Language::where('is_default', 1)->value('code') ?? 'en';
        $clean   = [];
        foreach ($tr as $locale => $fields) {
            if (!is_array($fields) || !preg_match('/^[a-z]{2,5}(-[A-Za-z]{2,4})?$/', (string) $locale)) continue;
            foreach (['desc', 'policy'] as $f) {
                $v = trim((string) ($fields[$f] ?? ''));
                if (trim(html_entity_decode(strip_tags($v)), " \t\n\r\0\x0B\u{A0}") !== '') $clean[$locale][$f] = \App\Models\Umrah::cleanHtml($v);
            }
        }

        $request->merge([
            'translations' => $clean,
            'desc'         => $clean[$default]['desc'] ?? '',
            'policy'       => $clean[$default]['policy'] ?? null,
        ]);
    }

    /** Store uploaded images (max MAX_IMAGES per package, saved ones included). */
    private function saveImages(Request $request, Tour $tour): void
    {
        $files = $request->file('images', []);
        $room  = self::MAX_IMAGES - $tour->images()->count();
        if (count($files) > $room) {
            throw \Illuminate\Validation\ValidationException::withMessages(['images' => 'A package can have at most ' . self::MAX_IMAGES . " images ({$room} more allowed)."]);
        }
        $uploadPath = public_path('assets/images/tours');
        if ($files && !file_exists($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }
        foreach ($files as $image) {
            $fileName = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
            $image->move($uploadPath, $fileName);
            TourImage::create(['tour_id' => $tour->id, 'image' => 'tours/' . $fileName]);
        }
    }

    public function create()
    {
        $packageTypes = TourPackageType::where('status', '1')->get();
        $inclusions   = TourInclusion::all();
        $exclusions   = TourExclusion::all();
        $airports     = DB::table('flights_airports')->where('status', '1')->get();

        if ($this->isAgent()) {
            return view('admin.tours.packages.create', [
                'packageTypes' => $packageTypes,
                'inclusions'   => $inclusions,
                'exclusions'   => $exclusions,
                'airports'     => $airports,
                'layout'       => 'agent.layouts.app',
                'formAction'   => route('agent.tours.store'),
                'backUrl'      => route('agent.tours.index'),
            ]);
        }

        return view('admin.tours.packages.create', compact('packageTypes', 'inclusions', 'exclusions', 'airports'));
    }

    public function store(Request $request)
    {
        $this->mergeDefaultTranslation($request);
        $validated = $request->validate([
            'name'          => 'required|string|max:225',
            'packege_type'  => 'required|string|max:225',
            'currceny'      => 'required|string|max:225',
            'price'         => 'required|string|max:225',
            'duration'      => 'required|string|max:225',
            'loaction'      => 'required|integer|exists:locations,id',
            'leaving_from'  => 'nullable|integer|exists:flights_airports,id',
            'going_to'      => 'nullable|integer|exists:flights_airports,id|different:leaving_from',
            // Fixed Date tours need their schedule; Open Date tours keep any old one untouched
            'checkin_date'  => 'required_if:availability_type,fixed|nullable|date',
            'checkout_date' => 'required_if:availability_type,fixed|nullable|date|after_or_equal:checkin_date', // same day allowed (1-day tours)
            'days'          => 'nullable|integer|min:0',
            'nights'        => 'nullable|integer|min:0',
            'class'         => 'nullable|string|max:255',
            'desc'          => 'required|string',
            'inclusions'    => 'nullable|array',
            'inclusions.*'  => 'integer|exists:tour_inclusions,id',
            'exclusions'    => 'nullable|array',
            'exclusions.*'  => 'integer|exists:tour_exclusions,id',
            'policy'        => 'required|string',
            'translations'          => 'nullable|array',
            'translations.*.desc'   => 'nullable|string',
            'translations.*.policy' => 'nullable|string',
            'featured'      => 'required|in:0,1',
            'status'        => 'required|in:0,1',
            'stars'         => 'nullable|string|max:225',
            'rating'        => 'required|string|max:225',
            'adults'        => 'required|integer|min:0',
            'childs'        => 'required|integer|min:0',
            'infants'       => 'required|integer|min:0',
            'images'        => 'nullable|array|max:' . self::MAX_IMAGES,
            'images.*'      => 'image|mimes:jpeg,png,jpg,webp|max:5120', // JPG, PNG, WEBP up to 5 MB
        ] + $this->availabilityRules());

        $this->applyAvailability($validated);

        $validated['inclusions'] = $request->inclusions ?? [];
        $validated['exclusions'] = $request->exclusions ?? [];

        if ($this->isAgent()) {
            $validated['agent_id']        = auth()->id();
            $validated['added_by']        = 'agent';
            $validated['approval_status'] = 'pending';
            $validated['status']          = '0';
        } else {
            $validated['added_by']        = 'admin';
            $validated['approval_status'] = 'approved';
        }

        $package = Tour::create($validated);

        $this->saveImages($request, $package);

        if ($this->isAgent()) {
            return redirect()->route('agent.tours.index')
                ->with('success', 'Tour package submitted for approval!');
        }

        return redirect()->route('admin.tours.packages.index')
            ->with('success', 'Tour Package created successfully!');
    }

    public function edit(Tour $tour)
    {
        if ($this->isAgent() && $tour->agent_id !== auth()->id()) {
            abort(403);
        }

        $packageTypes = TourPackageType::where('status', '1')->get();
        $inclusions   = TourInclusion::all();
        $exclusions   = TourExclusion::all();
        $airports     = DB::table('flights_airports')->where('status', '1')->get();
        $tour->load('images');

        if ($this->isAgent()) {
            return view('admin.tours.packages.edit', [
                'package'              => $tour,
                'packageTypes'         => $packageTypes,
                'inclusions'           => $inclusions,
                'exclusions'           => $exclusions,
                'airports'             => $airports,
                'layout'               => 'agent.layouts.app',
                'formAction'           => route('agent.tours.update', $tour->id),
                'formMethod'           => 'PUT',
                'backUrl'              => route('agent.tours.index'),
                'deleteImageRouteName' => 'agent.tours.image.destroy',
            ]);
        }

        return view('admin.tours.packages.edit', compact('tour', 'packageTypes', 'inclusions', 'exclusions', 'airports'));
    }

    public function update(Request $request, Tour $tour)
    {
        if ($this->isAgent() && $tour->agent_id !== auth()->id()) {
            abort(403);
        }

        $this->mergeDefaultTranslation($request);
        $validated = $request->validate([
            'name'          => 'required|string|max:225',
            'packege_type'  => 'required|string|max:225',
            'currceny'      => 'required|string|max:225',
            'price'         => 'required|string|max:225',
            'duration'      => 'required|string|max:225',
            'loaction'      => 'required|integer|exists:locations,id',
            'leaving_from'  => 'nullable|integer|exists:flights_airports,id',
            'going_to'      => 'nullable|integer|exists:flights_airports,id|different:leaving_from',
            // Fixed Date tours need their schedule; Open Date tours keep any old one untouched
            'checkin_date'  => 'required_if:availability_type,fixed|nullable|date',
            'checkout_date' => 'required_if:availability_type,fixed|nullable|date|after_or_equal:checkin_date', // same day allowed (1-day tours)
            'days'          => 'nullable|integer|min:0',
            'nights'        => 'nullable|integer|min:0',
            'class'         => 'nullable|string|max:255',
            'desc'          => 'required|string',
            'inclusions'    => 'nullable|array',
            'inclusions.*'  => 'integer|exists:tour_inclusions,id',
            'exclusions'    => 'nullable|array',
            'exclusions.*'  => 'integer|exists:tour_exclusions,id',
            'policy'        => 'required|string',
            'translations'          => 'nullable|array',
            'translations.*.desc'   => 'nullable|string',
            'translations.*.policy' => 'nullable|string',
            'featured'      => 'required|in:0,1',
            'status'        => 'required|in:0,1',
            'stars'         => 'nullable|string|max:225',
            'rating'        => 'required|string|max:225',
            'adults'        => 'required|integer|min:0',
            'childs'        => 'required|integer|min:0',
            'infants'       => 'required|integer|min:0',
            'images'        => 'nullable|array|max:' . self::MAX_IMAGES,
            'images.*'      => 'image|mimes:jpeg,png,jpg,webp|max:5120', // JPG, PNG, WEBP up to 5 MB
        ] + $this->availabilityRules());

        $this->applyAvailability($validated);

        $validated['inclusions'] = $request->inclusions ?? [];
        $validated['exclusions'] = $request->exclusions ?? [];

        if ($this->isAgent()) {
            $validated['approval_status'] = 'pending';
            $validated['status']          = '0';
        }

        $tour->update($validated);

        $this->saveImages($request, $tour);

        if ($this->isAgent()) {
            return redirect()->route('agent.tours.index')
                ->with('success', 'Tour package updated and resubmitted for approval!');
        }

        return redirect()->route('admin.tours.packages.index')
            ->with('success', 'Tour Package updated successfully!');
    }

    public function destroy(Tour $tour)
    {
        if ($this->isAgent() && $tour->agent_id !== auth()->id()) {
            abort(403);
        }

        foreach ($tour->images as $image) {
            $filePath = public_path('assets/images/' . $image->image);
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $image->delete();
        }

        $tour->delete();

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Tour Package deleted successfully!']);
        }

        if ($this->isAgent()) {
            return redirect()->route('agent.tours.index')
                ->with('success', 'Tour package deleted.');
        }

        return redirect()->route('admin.tours.packages.index')
            ->with('success', 'Tour Package deleted successfully!');
    }

    public function approve(Tour $tour)
    {
        $tour->update([
            'approval_status' => 'approved',
            'status'          => '1',
        ]);

        return redirect()->back()->with('success', 'Tour package approved and made active!');
    }

    public function reject(Tour $tour)
    {
        $tour->update([
            'approval_status' => 'rejected',
            'status'          => '0',
        ]);

        return redirect()->back()->with('success', 'Tour package submission rejected.');
    }

    public function toggleStatus(Tour $tour)
    {
        $tour->update(['status' => $tour->status == '1' ? '0' : '1']);

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Status updated successfully!']);
        }

        return redirect()->route('admin.tours.packages.index')
            ->with('success', 'Status updated successfully!');
    }

    public function toggleFeatured(Tour $tour)
    {
        $tour->update(['featured' => $tour->featured == '1' ? '0' : '1']);

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Featured status updated successfully!']);
        }

        return redirect()->route('admin.tours.packages.index')
            ->with('success', 'Featured status updated successfully!');
    }

    public function deleteImage(TourImage $image)
    {
        // Verify ownership if agent
        if ($this->isAgent()) {
            Tour::where('agent_id', auth()->id())->where('id', $image->tour_id)->firstOrFail();
        }

        $filePath = public_path('assets/images/' . $image->image);
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        $image->delete();

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Image deleted successfully!']);
        }

        return redirect()->back()->with('success', 'Image deleted successfully!');
    }
}
