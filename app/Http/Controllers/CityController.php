<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\City;
use App\Models\Province;
use Illuminate\Http\Request;

class CityController extends Controller
{
    /**
     * Display a listing of cities.
     */
    public function index()
    {
        $cities = City::orderByDesc('id')->get();
        $provinces = Province::orderBy('name')->get();

        return view('admin_panel.city.index', compact('cities', 'provinces'));
    }

    /**
     * Store a newly created or updated city in database.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'province' => 'nullable|string|max:255',
        ]);

        $name = trim($request->name);
        $province = trim((string) ($request->province ?? ''));

        $city = City::updateOrCreate(
            ['id' => $request->edit_id],
            [
                'name' => $name,
                'province' => $province !== '' ? $province : null,
            ]
        );

        // Keep linked areas synchronized when city name or province changes
        if ($request->edit_id) {
            Area::where('city_id', $city->id)->update([
                'city_name' => $city->name,
                'province' => $city->province,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'success' => true,
            'message' => $request->edit_id ? 'City updated successfully.' : 'City created successfully.',
            'city' => $city,
            'item' => [
                'id' => $city->id,
                'name' => $city->name,
                'province' => $city->province,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified city.
     */
    public function edit($id)
    {
        $city = City::findOrFail($id);

        return response()->json($city);
    }

    /**
     * Remove the specified city from database.
     */
    public function destroy($id)
    {
        City::findOrFail($id)->delete();

        return response()->json([
            'status' => 'deleted',
            'success' => 'City deleted successfully.',
            'reload' => true,
        ]);
    }
}
