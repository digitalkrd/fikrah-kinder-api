<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Guardian;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use App\Services\ApiResponseService;

class GuardianController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $guardians = Guardian::query()
            ->with(['user:id,name,phone_number,email', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('address', 'like', "%$search%")
                        ->orWhere('job', 'like', "%$search%")
                        ->orWhere('kinship', 'like', "%$search%");
                })
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($guardians, 'Guardians fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // User fields
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone_number' => 'required|string|max:20|unique:users,phone_number',
            'password' => 'required|string|min:8',

            // Guardian fields
            'address' => 'required|string|max:255',
            'job' => 'required|string|max:255',
            'kinship' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'],
            'password' => Hash::make($data['password']),
        ]);

        $guardianData = Arr::except($data, ['name', 'email', 'phone_number', 'password']);
        $guardianData['user_id'] = $user->id;
        $guardianData['added_by'] = $request->user()->id;

        $guardian = Guardian::create($guardianData);

        return ApiResponseService::success($guardian, 'Guardian created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $guardian = Guardian::with(['user:id,name,phone_number,email', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($guardian, 'Guardian retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $guardian = Guardian::findOrFail($id);
        $user = $guardian->user;

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone_number' => ['required', 'string', 'max:20', Rule::unique('users', 'phone_number')->ignore($user->id)],
            'password' => 'nullable|string|min:8',

            // Guardian fields
            'address' => 'required|string|max:255',
            'job' => 'required|string|max:255',
            'kinship' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $userData = Arr::only($data, ['name', 'email', 'phone_number']);
        if (!empty($data['password'])) {
            $userData['password'] = Hash::make($data['password']);
        }

        $user->update($userData);

        $guardianData = Arr::except($data, ['name', 'email', 'phone_number', 'password']);
        $guardian->update($guardianData);

        return ApiResponseService::success($guardian->fresh(), 'Guardian updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $guardian = Guardian::with('user')->findOrFail($id);
        $user = $guardian->user;

        $guardian->delete();

        if ($user) {
            $user->delete();
        }

        return ApiResponseService::success(null, 'Guardian deleted successfully');
    }
}
