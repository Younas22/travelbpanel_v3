<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Umrah;
use App\Models\UmrahPackageType;
use App\Models\UmrahInclusion;
use App\Models\UmrahExclusion;
use App\Models\UmrahImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UmrahController extends Controller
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

        $query = Umrah::with('images');

        if ($this->isAgent()) {
            $query->where('agent_id', auth()->id());
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('loaction', 'like', "%{$search}%")
                    ->orWhereIn('loaction', \App\Models\Location::where('city', 'like', "%{$search}%")->orWhere('country', 'like', "%{$search}%")->limit(200)->pluck('id'));
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($packageType) {
            $query->where('packege_type', $packageType);
        }

        $packages = $query->latest()->paginate(20);

        if ($this->isAgent()) {
            return view('agent.umrah.index', compact('packages'));
        }

        $packageTypes  = UmrahPackageType::where('status', '1')->get();
        $allInclusions = UmrahInclusion::all()->keyBy('id');
        $allExclusions = UmrahExclusion::all()->keyBy('id');
        $airports      = DB::table('flights_airports')->get()->keyBy('id');

        $stats = [
            'total'    => Umrah::count(),
            'active'   => Umrah::where('status', '1')->count(),
            'inactive' => Umrah::where('status', '0')->count(),
            'featured' => Umrah::where('featured', '1')->count(),
            'pending'  => Umrah::where('approval_status', 'pending')->count(),
        ];

        return view('admin.umrah.packages.index', compact(
            'packages', 'packageTypes', 'stats', 'search', 'status',
            'packageType', 'allInclusions', 'allExclusions', 'airports'
        ));
    }

    private const MAX_IMAGES = 10;

    /**
     * Nights in a duration text — same rules as the form:
     * "7 Days / 6 Nights", "6 nights" → 6 · "7 days" → 6 · "6/7", "6-7" → 6 · "5" → 4 (5 days).
     */
    public static function durationNights(?string $text): ?int
    {
        $t = strtolower((string) $text);
        if (preg_match('/(\d+)\s*(?:nights?|nts?)\b/', $t, $m)) return (int) $m[1];
        if (preg_match('/(\d+)\s*(?:days?|d)\b/', $t, $m)) return max((int) $m[1] - 1, 0);
        preg_match_all('/\d+/', $t, $all);
        $nums = array_values(array_filter(array_map('intval', $all[0]), fn ($n) => $n > 0));
        if (count($nums) >= 2) return min($nums[0], $nums[1]);
        if (count($nums) === 1) return max($nums[0] - 1, 0);
        return null;
    }

    /** Check-out and Makkah + Madinah nights must match the duration. */
    private function checkDuration(array $v): void
    {
        $nights = self::durationNights($v['duration'] ?? null);
        if ($nights === null || $nights < 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['duration' => 'Enter the duration as e.g. "7 Days / 6 Nights", "6 nights", "7 days", "6/7" or "6-7".']);
        }
        $errors = [];
        $stay = \Carbon\Carbon::parse($v['checkin_date'])->diffInDays(\Carbon\Carbon::parse($v['checkout_date']));
        if ((int) $stay !== $nights) {
            $errors['checkout_date'] = "Your duration is {$nights} nights — check-out must be {$nights} nights after check-in.";
        }
        if ((int) $v['night_in_mekkah'] + (int) $v['night_in_madina'] !== $nights) {
            $errors['night_in_madina'] = "Makkah + Madinah nights must add up to {$nights} (your duration).";
        }
        if ($errors) throw \Illuminate\Validation\ValidationException::withMessages($errors);
    }

    /**
     * Description / Policy come per language (translations[locale][desc|policy]).
     * The default language also fills the existing desc / policy columns, which the
     * rest of the site and the "Description is required" rule use.
     */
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
    private function saveImages(Request $request, Umrah $umrah): void
    {
        $files = $request->file('images', []);
        $room  = self::MAX_IMAGES - $umrah->images()->count();
        if (count($files) > $room) {
            throw \Illuminate\Validation\ValidationException::withMessages(['images' => "A package can have at most " . self::MAX_IMAGES . " images ({$room} more allowed)."]);
        }

        $uploadPath = public_path('assets/images/umrah');
        if ($files && !file_exists($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }
        foreach ($files as $image) {
            $fileName = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
            $image->move($uploadPath, $fileName);
            UmrahImage::create(['umrah_id' => $umrah->id, 'image' => 'umrah/' . $fileName]);
        }
    }

    /** Location dropdown (Select2): 10 per page, filtered by the typed keyword, more on scroll. */
    public function locations(Request $request)
    {
        $q    = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $per  = 10;

        $query = \App\Models\Location::query()->select('id', 'city', 'country')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('city', 'like', "%{$q}%")->orWhere('country', 'like', "%{$q}%")))
            ->when($q !== '', fn ($w) => $w->orderByRaw('city LIKE ? DESC', ["{$q}%"]))
            ->orderBy('city');

        $rows = $query->skip(($page - 1) * $per)->take($per + 1)->get();

        return response()->json([
            'results'    => $rows->take($per)->map(fn ($l) => ['id' => $l->id, 'text' => $l->city . ', ' . $l->country])->values(),
            'pagination' => ['more' => $rows->count() > $per],
        ]);
    }

    public function create()
    {
        $packageTypes = UmrahPackageType::where('status', '1')->get();
        $inclusions   = UmrahInclusion::all();
        $exclusions   = UmrahExclusion::all();
        $airports     = DB::table('flights_airports')->where('status', '1')->get();

        if ($this->isAgent()) {
            return view('admin.umrah.packages.create', [
                'packageTypes' => $packageTypes,
                'inclusions'   => $inclusions,
                'exclusions'   => $exclusions,
                'airports'     => $airports,
                'layout'       => 'agent.layouts.app',
                'formAction'   => route('agent.umrah.store'),
                'backUrl'      => route('agent.umrah.index'),
            ]);
        }

        return view('admin.umrah.packages.create', compact('packageTypes', 'inclusions', 'exclusions', 'airports'));
    }

    public function store(Request $request)
    {
        $this->mergeDefaultTranslation($request);
        $validated = $request->validate([
            'name'             => 'required|string|max:225',
            'packege_type'     => 'required|string|max:225',
            'currceny'         => 'required|string|max:225',
            'price'            => 'required|string|max:225',
            'duration'         => 'required|string|max:225',
            'loaction'         => 'required|integer|exists:locations,id', // locations.id, picked from the searchable dropdown
            'leaving_from'     => 'required|integer|exists:flights_airports,id',
            'going_to'         => 'required|integer|exists:flights_airports,id|different:leaving_from',
            'checkin_date'     => 'required|date',
            'checkout_date'    => 'required|date|after:checkin_date',
            'night_in_mekkah'  => 'required|integer|min:0',
            'night_in_madina'  => 'required|integer|min:0',
            'class'            => 'required|string|max:255',
            'desc'             => 'required|string',
            'inclusions'       => 'nullable|array',
            'inclusions.*'     => 'integer|exists:umrah_inclusions,id',
            'exclusions'       => 'nullable|array',
            'exclusions.*'     => 'integer|exists:umrah_exclusions,id',
            'policy'           => 'required|string',
            'translations'          => 'nullable|array',
            'translations.*.desc'   => 'nullable|string',
            'translations.*.policy' => 'nullable|string',
            'featured'         => 'required|in:0,1',
            'status'           => 'required|in:0,1',
            'stars'            => 'required|string|max:225',
            'rating'           => 'required|string|max:225',
            'adults'           => 'required|integer|min:0',
            'childs'           => 'required|integer|min:0',
            'infants'          => 'required|integer|min:0',
            'images'           => 'nullable|array|max:' . self::MAX_IMAGES,
            'images.*'         => 'image|mimes:jpeg,png,jpg,webp|max:5120', // JPG, PNG, WEBP up to 5 MB
        ]);
        $this->checkDuration($validated);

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

        $package = Umrah::create($validated);

        $this->saveImages($request, $package);

        if ($this->isAgent()) {
            return redirect()->route('agent.umrah.index')
                ->with('success', 'Umrah package submitted for approval!');
        }

        return redirect()->route('admin.umrah.packages.index')
            ->with('success', 'Umrah Package created successfully!');
    }

    public function edit(Umrah $umrah)
    {
        if ($this->isAgent() && $umrah->agent_id !== auth()->id()) {
            abort(403);
        }

        $packageTypes = UmrahPackageType::where('status', '1')->get();
        $inclusions   = UmrahInclusion::all();
        $exclusions   = UmrahExclusion::all();
        $airports     = DB::table('flights_airports')->where('status', '1')->get();
        $umrah->load('images');

        if ($this->isAgent()) {
            return view('admin.umrah.packages.edit', [
                'umrah'                => $umrah,
                'packageTypes'         => $packageTypes,
                'inclusions'           => $inclusions,
                'exclusions'           => $exclusions,
                'airports'             => $airports,
                'layout'               => 'agent.layouts.app',
                'formAction'           => route('agent.umrah.update', $umrah->id),
                'formMethod'           => 'PUT',
                'backUrl'              => route('agent.umrah.index'),
                'deleteImageRouteName' => 'agent.umrah.image.destroy',
            ]);
        }

        return view('admin.umrah.packages.edit', compact('umrah', 'packageTypes', 'inclusions', 'exclusions', 'airports'));
    }

    public function update(Request $request, Umrah $umrah)
    {
        $this->mergeDefaultTranslation($request);
        if ($this->isAgent() && $umrah->agent_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'name'             => 'required|string|max:225',
            'packege_type'     => 'required|string|max:225',
            'currceny'         => 'required|string|max:225',
            'price'            => 'required|string|max:225',
            'duration'         => 'required|string|max:225',
            'loaction'         => 'required|integer|exists:locations,id', // locations.id, picked from the searchable dropdown
            'leaving_from'     => 'required|integer|exists:flights_airports,id',
            'going_to'         => 'required|integer|exists:flights_airports,id|different:leaving_from',
            'checkin_date'     => 'required|date',
            'checkout_date'    => 'required|date|after:checkin_date',
            'night_in_mekkah'  => 'required|integer|min:0',
            'night_in_madina'  => 'required|integer|min:0',
            'class'            => 'required|string|max:255',
            'desc'             => 'required|string',
            'inclusions'       => 'nullable|array',
            'inclusions.*'     => 'integer|exists:umrah_inclusions,id',
            'exclusions'       => 'nullable|array',
            'exclusions.*'     => 'integer|exists:umrah_exclusions,id',
            'policy'           => 'required|string',
            'translations'          => 'nullable|array',
            'translations.*.desc'   => 'nullable|string',
            'translations.*.policy' => 'nullable|string',
            'featured'         => 'required|in:0,1',
            'status'           => 'required|in:0,1',
            'stars'            => 'required|string|max:225',
            'rating'           => 'required|string|max:225',
            'adults'           => 'required|integer|min:0',
            'childs'           => 'required|integer|min:0',
            'infants'          => 'required|integer|min:0',
            'images'           => 'nullable|array|max:' . self::MAX_IMAGES,
            'images.*'         => 'image|mimes:jpeg,png,jpg,webp|max:5120', // JPG, PNG, WEBP up to 5 MB
        ]);
        $this->checkDuration($validated);

        $validated['inclusions'] = $request->inclusions ?? [];
        $validated['exclusions'] = $request->exclusions ?? [];

        if ($this->isAgent()) {
            $validated['approval_status'] = 'pending';
            $validated['status']          = '0';
        }

        $umrah->update($validated);

        $this->saveImages($request, $umrah);

        if ($this->isAgent()) {
            return redirect()->route('agent.umrah.index')
                ->with('success', 'Umrah package updated and resubmitted for approval!');
        }

        return redirect()->route('admin.umrah.packages.index')
            ->with('success', 'Umrah Package updated successfully!');
    }

    public function destroy(Umrah $umrah)
    {
        if ($this->isAgent() && $umrah->agent_id !== auth()->id()) {
            abort(403);
        }

        foreach ($umrah->images as $image) {
            $filePath = public_path('assets/images/' . $image->image);
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $image->delete();
        }

        $umrah->delete();

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Umrah Package deleted successfully!']);
        }

        if ($this->isAgent()) {
            return redirect()->route('agent.umrah.index')
                ->with('success', 'Umrah package deleted.');
        }

        return redirect()->route('admin.umrah.packages.index')
            ->with('success', 'Umrah Package deleted successfully!');
    }

    public function approve(Umrah $umrah)
    {
        $umrah->update([
            'approval_status' => 'approved',
            'status'          => '1',
        ]);

        return redirect()->back()->with('success', 'Umrah package approved and made active!');
    }

    public function reject(Umrah $umrah)
    {
        $umrah->update([
            'approval_status' => 'rejected',
            'status'          => '0',
        ]);

        return redirect()->back()->with('success', 'Umrah package submission rejected.');
    }

    public function toggleStatus(Umrah $umrah)
    {
        $umrah->update(['status' => $umrah->status == '1' ? '0' : '1']);

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Status updated successfully!']);
        }

        return redirect()->route('admin.umrah.packages.index')
            ->with('success', 'Status updated successfully!');
    }

    public function toggleFeatured(Umrah $umrah)
    {
        $umrah->update(['featured' => $umrah->featured == '1' ? '0' : '1']);

        if (request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Featured status updated successfully!']);
        }

        return redirect()->route('admin.umrah.packages.index')
            ->with('success', 'Featured status updated successfully!');
    }

    public function deleteImage(UmrahImage $image)
    {
        if ($this->isAgent()) {
            Umrah::where('agent_id', auth()->id())->where('id', $image->umrah_id)->firstOrFail();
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
