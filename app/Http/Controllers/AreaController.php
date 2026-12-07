<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\City;
use App\Models\Province;
use Illuminate\Http\Request;

class AreaController extends Controller
{
    /**
     * Display a listing of areas.
     */
    public function index()
    {
        $areas = Area::with('city')->orderByDesc('id')->get();
        $cities = City::orderBy('name')->get();
        $provinces = Province::orderBy('name')->get();

        return view('admin_panel.area.index', compact('areas', 'cities', 'provinces'));
    }

    /**
     * Store a newly created or updated area in database.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'city_id' => 'required|exists:cities,id',
            'province' => 'nullable|string|max:255',
        ]);

        $city = City::findOrFail($request->city_id);
        $province = trim((string) ($request->province ?? ''));
        if ($province === '' && ! empty($city->province)) {
            $province = $city->province;
        }

        $area = Area::updateOrCreate(
            ['id' => $request->edit_id],
            [
                'name' => trim($request->name),
                'city_id' => $city->id,
                'city_name' => $city->name,
                'province' => $province !== '' ? $province : null,
            ]
        );

        return response()->json([
            'status' => 'success',
            'success' => true,
            'message' => $request->edit_id ? 'Area updated successfully.' : 'Area created successfully.',
            'area' => $area,
            'item' => [
                'id' => $area->id,
                'name' => $area->name,
                'city_id' => $area->city_id,
                'city_name' => $area->city_name,
                'province' => $area->province,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified area.
     */
    public function edit($id)
    {
        $area = Area::findOrFail($id);

        return response()->json($area);
    }

    /**
     * Remove the specified area from database.
     */
    public function destroy($id)
    {
        Area::findOrFail($id)->delete();

        return response()->json([
            'status' => 'deleted',
            'success' => 'Area deleted successfully.',
            'reload' => true,
        ]);
    }
}
