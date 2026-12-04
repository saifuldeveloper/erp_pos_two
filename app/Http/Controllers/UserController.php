<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\Biller;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Roles;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    protected UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
        $this->middleware('check_permission:users-index')->only('index');
        $this->middleware('check_permission:users-add')->only(['create', 'store']);
        $this->middleware('check_permission:users-edit')->only(['edit', 'update']);
        $this->middleware('check_permission:users-delete')->only(['destroy', 'deleteBySelection']);
    }

    public function index()
    {
        $indexData = $this->userService->getIndexData();
        return view('backend.user.index', $indexData);
    }

    public function create()
    {
        $formData = $this->userService->getCreateFormData();
        return view('backend.user.create', $formData);
    }

    public function generatePassword()
    {
        return $this->userService->generatePassword();
    }

    public function store(StoreUserRequest $request)
    {
        $data = $request->all();

        // Non-admins cannot create Admin or Owner users
        if (Auth::user()->role_id > 2 && isset($data['role_id']) && $data['role_id'] <= 2) {
            return redirect()->back()->with('not_permitted', 'Sorry! You are not allowed to create an Admin user');
        }

        $result = $this->userService->createUser($data);

        return redirect('user')->with('message1', $result['message']);
    }

    public function edit($id)
    {
        $formData = $this->userService->getEditFormData($id);
        if (Auth::user()->role_id > 2 && $formData['lims_user_data']->role_id <= 2) {
            return redirect('user')->with('not_permitted', 'Sorry! You are not allowed to edit an Admin user');
        }

        return view('backend.user.edit', $formData);
    }

    public function update(UpdateUserRequest $request, $id)
    {
        $targetUser = User::findOrFail($id);
        $data = $request->all();

        // Security Guardrail: Non-admin users (role_id > 2) cannot edit Admin/Owner users, change their own role, or assign Admin/Owner roles (role_id <= 2)
        if (Auth::user()->role_id > 2) {
            if ($targetUser->role_id <= 2) {
                return redirect('user')->with('not_permitted', 'Sorry! You are not allowed to edit an Admin user');
            }
            if (Auth::id() == $id) {
                $data['role_id'] = $targetUser->role_id;
                $data['is_active'] = $targetUser->is_active;
            } elseif (isset($data['role_id']) && $data['role_id'] <= 2) {
                $data['role_id'] = $targetUser->role_id;
            }
        }

        $this->userService->updateUser($id, $data);

        return redirect('user')->with('message2', 'Data updated successfully');
    }

    public function profile($id)
    {
        if ((int) $id !== Auth::id()) {
            return redirect()->route('user.profile', Auth::id())
                ->with('not_permitted', 'Sorry! You are not allowed to access another user profile.');
        }

        $lims_user_data = User::findOrFail($id);
        return view('backend.user.profile', compact('lims_user_data'));
    }

    public function profileUpdate(Request $request, $id)
    {
        if ((int) $id !== Auth::id()) {
            return redirect()->route('user.profile', Auth::id())
                ->with('not_permitted', 'Sorry! You are not allowed to update another user profile.');
        }

        $this->validate($request, [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users')->ignore($id)->where(function ($query) {
                    return $query->where('is_deleted', false);
                }),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users')->ignore($id)->where(function ($query) {
                    return $query->where('is_deleted', false);
                }),
            ],
            'phone'        => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
        ]);

        $this->userService->updateProfile($id, $request->only(['name', 'email', 'phone', 'company_name']));

        return redirect()->back()->with('message3', 'Data updated successfully');
    }

    public function changePassword(Request $request, $id)
    {
        if ((int) $id !== Auth::id()) {
            return redirect()->route('user.profile', Auth::id())
                ->with('not_permitted', 'Sorry! You are not allowed to change another user password.');
        }

        $this->validate($request, [
            'current_pass' => ['required', 'string'],
            'new_pass'     => ['required', 'string', 'min:4'],
            'confirm_pass' => ['required', 'string', 'same:new_pass'],
        ]);

        $success = $this->userService->changePassword($id, $request->only(['current_pass', 'new_pass']));
        if ($success) {
            return redirect()->back()->with('message3', 'Password changed successfully');
        }

        return redirect()->back()->with('message1', "Current Password doesn't match");
    }

    public function deleteBySelection(Request $request)
    {
        $user_ids = $request['userIdArray'] ?? [];
        $this->userService->deleteMultipleUsers($user_ids);

        return 'User deleted successfully!';
    }

    public function destroy($id)
    {
        $this->userService->deleteUser($id);

        return redirect('user')->with('message3', 'Data deleted successfullly');
    }

    public function allUsers()
    {
        $lims_user_list = User::where('is_deleted', false)->get();
        return response()->json($lims_user_list);
    }

    public function notificationUsers()
    {
        $lims_user_list = User::where([
            ['is_deleted', false],
            ['id', '!=', Auth::id()]
        ])->get();

        return response()->json($lims_user_list);
    }
}
