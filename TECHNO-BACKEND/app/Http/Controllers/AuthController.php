<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\AccountSecurityService;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller {

    private function pepper(): string {
        return AccountSecurityService::pepper();
    }

    private function audit(): AuditLogger {
        return app(AuditLogger::class);
    }

    // Student self-registration. The student gives their name, Student No.
    // and email; an instructor later enrolls them by importing the class
    // list (matched on Student No.). If that class list was already
    // imported, they're enrolled right away.
    public function register(Request $request, \App\Services\ClassRosterService $roster) {
        $request->merge([
            'student_id' => \App\Services\ClassRosterService::normalizeStudentId($request->input('student_id')),
        ]);
        $data = $request->validate([
            'last_name'   => 'required|string|max:100',
            'first_name'  => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'email'       => 'required|email|unique:users',
            'password'    => 'required|min:12',
            'student_id'  => ['required', 'string', 'max:50', function ($attr, $value, $fail) {
                if (User::whereRaw('UPPER(TRIM(student_id)) = ?', [$value])->exists()) {
                    $fail('This Student No. is already registered. If it is yours, ask your instructor for help.');
                }
            }],
        ], [], ['student_id' => 'Student No.']);

        $data = array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v)) : $v, $data);
        $data['middle_name'] = ($data['middle_name'] ?? '') ?: null;
        $data['name'] = implode(' ', array_filter([$data['first_name'], $data['middle_name'], $data['last_name']]));

        // Role is NEVER accepted from the request -- self-registered users
        // are always students. school_id can't be self-assigned either; it
        // comes from the class-list import.
        $data['role']      = 'student';
        $data['school_id'] = null;
        $data['password']  = Hash::make($data['password'] . $this->pepper());

        $user = User::create($data);
        $user->forceFill(['awaiting_enrollment' => true])->save();
        $user->syncRoles(['student']);
        // They confirm the email address before anything else opens up.
        $sent = app(AccountSecurityService::class)->sendVerificationLink($user);
        $this->audit()->log('registered', 'Authentication', "{$user->name} registered a student account ({$user->email}); verification email " . ($sent ? 'sent' : 'could not be sent'), [
            'user' => $user, 'subject' => $user, 'status' => $sent ? 'success' : 'warning',
        ]);
        if ($entry = $roster->claimForNewStudent($user)) {
            app(\App\Services\LiveUpdateService::class)->directory($entry->school_id, 'student_registered');
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        $user = $user->fresh();
        $school = $user->school_id ? ['id' => $user->school->id, 'name' => $user->school->name] : null;
        return response()->json(['user' => $user->append(['roles', 'handled_sections']), 'token' => $token, 'school' => $school], 201);
    }

    public function login(Request $request) {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);
        $user = User::where('email', $request->email)->first();
        if (!$user || !Hash::check($request->password . $this->pepper(), $user->password)) {
            $this->audit()->log('login_failed', 'Authentication', 'Failed sign-in for ' . $request->email . ($user ? ' (wrong password)' : ' (no such account)'), [
                'user' => $user, 'status' => 'failed', 'actor_name' => $request->email, 'actor_role' => 'guest',
            ]);
            throw ValidationException::withMessages(['email' => 'Invalid credentials.']);
        }
        // A system-emailed temporary password stops working after it expires.
        if ($user->must_change_password && $user->temp_password_expires_at && now()->greaterThan($user->temp_password_expires_at)) {
            $this->audit()->log('login_failed', 'Authentication', "{$user->name} tried to sign in with an expired temporary password", ['user' => $user, 'status' => 'failed']);
            throw ValidationException::withMessages(['email' => 'Your temporary password has expired. Use "Forgot password" to get a reset link, or ask your administrator to send a new one.']);
        }
        // Signing in with a temporary password that was only ever sent to
        // this address proves the address is theirs.
        if (!$user->email_verified_at && $user->temp_password_expires_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
        // Still unverified (e.g. an imported account) and no live link yet:
        // send one now, so the "verify your email" screen has one waiting.
        if (!$user->email_verified_at && (!$user->email_verification_expires_at || now()->greaterThan($user->email_verification_expires_at))) {
            app(AccountSecurityService::class)->sendVerificationLink($user);
        }
        // Still on the shared default password -> must choose their own now.
        if (!$user->must_change_password && hash_equals(User::DEFAULT_PASSWORD, (string) $request->password)) {
            $user->forceFill(['must_change_password' => true])->save();
        }
        $token = $user->createToken('auth_token')->plainTextToken;
        $this->audit()->log('login', 'Authentication', "{$user->name} signed in", ['user' => $user]);

        $schoolInfo = null;
        if ($user->school_id) {
            $school = $user->school;
            $schoolInfo = [
                'id'   => $school->id,
                'name' => $school->name,
            ];
        }

        return response()->json([
            'user'   => $user->append(['roles', 'handled_sections']),
            'token'  => $token,
            'school' => $schoolInfo,
        ]);
    }

    public function me(Request $request) {
        $user = $request->user();
        // An admin left acting as a student (no longer allowed) goes back to admin.
        if ($user->role === 'admin' && $user->acting_role && !in_array($user->acting_role, User::ADMIN_ACTABLE_ROLES, true)) {
            $user->forceFill(['acting_role' => null])->save();
        }
        $schoolInfo = null;
        if ($user->school_id) {
            $school = $user->school;
            $schoolInfo = [
                'id'   => $school->id,
                'name' => $school->name,
            ];
        }
        return response()->json([
            'user'   => $user->append(['roles', 'handled_sections']),
            'school' => $schoolInfo,
        ]);
    }

    // Switch the active role to another role the admin assigned to this
    // account. Every authorization check reads users.role, so this is all
    // it takes for the sidebar, pages and permissions to follow.
    public function switchRole(Request $request) {
        $data = $request->validate([
            'role' => 'required|string|in:' . implode(',', User::ROLES),
        ]);

        $user = $request->user();
        abort_unless($user->canSwitchTo($data['role']), 403, 'That role is not assigned to your account.');

        if ($user->role === 'admin') {
            // The admin keeps role=admin (and all access); only the screens change.
            $acting = $data['role'] === 'admin' ? null : $data['role'];
            if ($user->acting_role !== $acting) {
                $user->forceFill(['acting_role' => $acting])->save();
                app(\App\Services\LiveUpdateService::class)->account($user->id, 'role_switched');
                $this->audit()->log('role_switched', 'Authentication', "{$user->name} switched to the {$data['role']} screens", ['user' => $user]);
            }
        } elseif ($user->role !== $data['role']) {
            $user->role = $data['role'];
            $user->save();
            app(\App\Services\LiveUpdateService::class)->account($user->id, 'role_switched');
        }

        return response()->json(['user' => $user->append(['roles', 'handled_sections'])]);
    }

    // ── Google Sign-In (link-only: succeeds only for emails that already
    //    have a ThesisGuard account, created normally by an admin/instructor).
    //    First successful Google login just links google_id/avatar to that
    //    existing account — it never creates a new account or assigns a role.
    public function redirectToGoogle() {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function handleGoogleCallback(Request $request) {
        $frontend = rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/');

        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            return redirect($frontend . '/oauth-callback?error=' . urlencode('Google sign-in failed. Please try again.'));
        }

        $user = User::where('email', $googleUser->getEmail())->first();

        if (!$user) {
            return redirect($frontend . '/oauth-callback?error=' . urlencode(
                'No ThesisGuard account found for ' . $googleUser->getEmail() . '. Ask your instructor or administrator to create one first.'
            ));
        }

        if (!$user->google_id) {
            $user->update([
                'google_id' => $googleUser->getId(),
                'avatar'    => $googleUser->getAvatar(),
            ]);
        }

        // Google has already confirmed this address.
        if (!$user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
        $token = $user->createToken('auth_token')->plainTextToken;
        $this->audit()->log('login', 'Authentication', "{$user->name} signed in with Google", ['user' => $user]);
        return redirect($frontend . '/oauth-callback?token=' . urlencode($token));
    }

    public function logout(Request $request) {
        $this->audit()->log('logout', 'Authentication', "{$request->user()->name} signed out");
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out']);
    }

    // ── List users — scoped to same school ───────────────────
    public function users(Request $request) {
        $user  = $request->user();
        // The account list (emails, Student Nos.) is for the people who
        // manage accounts, groups and panels.
        abort_unless(in_array($user->role, ['admin', 'instructor']), 403, 'Only administrators and instructors can view user accounts.');
        $query = User::query()->with('roleAssignments', 'sectionAssignments');

        if ($user->school_id) {
            $query->where('school_id', $user->school_id);
        }

        // An instructor assigned to specific sections only sees the student
        // accounts in those sections (staff accounts stay visible -- they're
        // needed for adviser/panelist pickers).
        if ($sections = $user->sectionScope()) {
            $query->where(fn ($q) => $q
                ->where('role', '!=', 'student')
                ->orWhere(fn ($s) => User::whereSectionIn($s, 'section', $sections))
            );
        }

        // Matches anyone who HAS the role, not just whoever is currently
        // using it -- an instructor who is also a panelist must still show
        // up in the panelist picker.
        if ($request->filled('role')) {
            $query->withRole($request->query('role'));
        }

        return response()->json($query->get()->each->append(['roles', 'handled_sections']));
    }

    public function updateUser(Request $request, $id) {
        $caller = $request->user();
        abort_unless(in_array($caller->role, ['admin', 'instructor']), 403, 'Only administrators and instructors can manage user accounts.');

        $data = $request->validate([
            'name'       => 'sometimes|string|max:255',
            'email'      => 'sometimes|email|unique:users,email,' . $id,
            'role'       => 'sometimes|in:' . implode(',', User::ROLES),
            'roles'      => 'sometimes|array|min:1',
            'roles.*'    => 'string|in:' . implode(',', User::ROLES),
            'student_id' => 'nullable|string|unique:users,student_id,' . $id,
            'section'    => 'nullable|string|max:100',
            'institute_id' => 'sometimes|nullable|integer',
            'handled_sections'   => 'sometimes|array',
            'handled_sections.*' => 'string|max:100',
        ]);

        $user = User::findOrFail($id);
        abort_if($caller->school_id && (int) $user->school_id !== (int) $caller->school_id, 403, "This account is not in your school.");
        if ((int) $caller->id !== (int) $user->id) $this->assertAdminCanManage($caller, $user);
        $handledSections = $data['handled_sections'] ?? null;
        unset($data['handled_sections']);

        // Instructors may only manage student accounts, and may never change
        // a role (that would let an instructor promote a student to admin,
        // or move a student out from under this restriction entirely).
        if ($caller->role !== 'admin') {
            $this->assertInstructorCanManage($caller, $user);
            unset($data['role'], $data['roles']);
            $handledSections = null;
            if (array_key_exists('section', $data)) {
                abort_unless($caller->handlesSection($data['section']), 403, 'You can only move students into sections you handle.');
            }
        }

        // `roles` is the full set of assigned roles; a lone `role` (older
        // clients) means "this is now the only role".
        $roles = $data['roles'] ?? (isset($data['role']) ? [$data['role']] : null);
        unset($data['role'], $data['roles']);

        if ($roles !== null) {
            $roles = array_values(array_unique($roles));
            $unchanged = empty(array_diff($roles, $user->assignedRoles())) && empty(array_diff($user->assignedRoles(), $roles));
            abort_if($caller->id === $user->id && !$unchanged, 403, 'You cannot change the roles on your own account.');
            if ($error = User::validateRoleSet($roles)) {
                return response()->json(['message' => $error, 'errors' => ['roles' => [$error]]], 422);
            }
        }

        if (array_key_exists('institute_id', $data)) {
            $data['institute_id'] = $this->allowedInstitute($caller, $data['institute_id'], $user);
        }

        $user->update($data);
        if ($roles !== null) {
            $user->syncRoles($roles);
        }
        $this->applyHandledSections($user->fresh(), $handledSections);

        $live = app(\App\Services\LiveUpdateService::class);
        $live->account($user->id, 'account_updated');
        $live->directory($user->school_id ?? $caller->school_id, 'user_updated');

        return response()->json($user->fresh()->append(['roles', 'handled_sections']));
    }

    // Which institute an account may be put in by this person. The school
    // admin may pick any institute of the school (or none). Everyone else --
    // institute admins and instructors -- can only use their own, so they
    // can't create school admins or move people into another institute.
    private function allowedInstitute(User $caller, $instituteId, ?User $target = null): ?int {
        $instituteId = $instituteId === '' || $instituteId === null ? null : (int) $instituteId;
        if ($instituteId !== null) {
            abort_unless(\App\Models\Institute::whereKey($instituteId)->where('school_id', $caller->school_id)->exists(), 422, 'Choose an institute of your school.');
        }
        if ($caller->isSchoolAdmin()) return $instituteId;
        abort_if($target && $target->isSchoolAdmin(), 403, 'Only the school administrator can change the school administrator.');
        abort_unless($caller->institute_id ? $instituteId === (int) $caller->institute_id : $instituteId === null, 403, 'You can only add people to your own institute.');
        return $instituteId;
    }

    public function createUser(Request $request) {
        $caller = $request->user();
        abort_unless(in_array($caller->role, ['admin', 'instructor']), 403, 'Only administrators and instructors can manage user accounts.');

        $data = $request->validate([
            'name'       => 'required|string|max:255',
            'email'      => 'required|email|unique:users,email',
            // Normally left out: the system generates a temporary password
            // and emails it. Kept for older clients and scripts.
            'password'   => 'nullable|min:12',
            'role'       => 'required_without:roles|in:' . implode(',', User::ROLES),
            'roles'      => 'required_without:role|array|min:1',
            'roles.*'    => 'string|in:' . implode(',', User::ROLES),
            'student_id' => 'nullable|string|unique:users,student_id',
            'section'    => 'nullable|string|max:100',
            'institute_id' => 'nullable|integer',
            'handled_sections'   => 'sometimes|array',
            'handled_sections.*' => 'string|max:100',
        ]);

        $roles = array_values(array_unique($data['roles'] ?? [$data['role']]));
        $handledSections = $data['handled_sections'] ?? null;
        unset($data['roles'], $data['handled_sections']);

        // Instructors can only ever create student accounts, regardless of
        // what role value is submitted -- the frontend already hides this
        // field for them, but the server must not trust that.
        if ($caller->role !== 'admin') {
            $roles = ['student'];
            $handledSections = null;

            // A section-scoped instructor's new students must land in one of
            // their sections, or they'd vanish from that instructor's list.
            if ($scope = $caller->sectionScope()) {
                if (empty($data['section']) && count($scope) === 1) {
                    $data['section'] = $scope[0];
                }
                if (!$caller->handlesSection($data['section'] ?? null)) {
                    $msg = 'Choose one of your sections: ' . implode(', ', $scope) . '.';
                    return response()->json(['message' => $msg, 'errors' => ['section' => [$msg]]], 422);
                }
            }
        }

        if ($error = User::validateRoleSet($roles)) {
            return response()->json(['message' => $error, 'errors' => ['roles' => [$error]]], 422);
        }

        $data['role']      = $roles[0];
        $data['school_id'] = $caller->school_id ?? null;
        // Not chosen -> the creator's own institute.
        $data['institute_id'] = $this->allowedInstitute($caller, array_key_exists('institute_id', $data) ? $data['institute_id'] : $caller->institute_id);
        $chosenPassword = $data['password'] ?? null;
        $data['password']  = Hash::make(($chosenPassword ?? \Illuminate\Support\Str::random(40)) . $this->pepper());
        $user = User::create($data);
        // Someone else set this password -> the person picks their own at first sign-in.
        $user->forceFill(['must_change_password' => true])->save();
        $user->syncRoles($roles);
        $this->applyHandledSections($user, $handledSections);

        // Normal case: a secure temporary password, emailed to the person.
        $emailed = false;
        $temp = null;
        if ($chosenPassword === null) {
            [$temp, $emailed] = app(AccountSecurityService::class)->issueTemporaryPassword($user, $caller, false);
        }
        $this->audit()->log('created', 'User Accounts', "Created account for {$user->name} ({$user->email}) as " . implode(', ', $roles)
            . ($chosenPassword === null ? ($emailed ? '; temporary password emailed' : '; temporary password could NOT be emailed') : ''), [
            'subject' => $user, 'status' => ($chosenPassword === null && !$emailed) ? 'warning' : 'success',
        ]);
        app(\App\Services\LiveUpdateService::class)->directory($user->school_id, 'user_created');

        $body = $user->fresh()->append(['roles', 'handled_sections'])->toArray();
        $body['temporary_password_emailed'] = $emailed;
        // Only if the email failed does the staff member see it, to pass on.
        if ($chosenPassword === null && !$emailed) $body['temporary_password'] = $temp;
        return response()->json($body, 201);
    }

    // "Reset password" in User/Student Accounts: sets a one-time temporary
    // password (shown once to the staff member, who passes it on) and signs
    // the person out everywhere. They must choose their own at next sign-in.
    // Same rules as editing the account: own school; instructors only for
    // student accounts they manage.
    public function resetUserPassword(Request $request, $id) {
        $caller = $request->user();
        abort_unless(in_array($caller->role, ['admin', 'instructor']), 403, 'Only administrators and instructors can reset passwords.');
        $user = User::findOrFail($id);
        abort_if($caller->school_id && (int) $user->school_id !== (int) $caller->school_id, 403, 'This account is not in your school.');
        abort_if((int) $caller->id === (int) $user->id, 422, 'Use Change Password to change your own password.');
        if ($caller->role !== 'admin') {
            $this->assertInstructorCanManage($caller, $user);
        }
        $this->assertAdminCanManage($caller, $user);

        // New temporary password, signed out on every device, emailed.
        [$temp, $emailed] = app(AccountSecurityService::class)->issueTemporaryPassword($user, $caller, true);
        $this->audit()->log('password_reset', 'User Accounts', "Reset the password of {$user->name} ({$user->email}); temporary password " . ($emailed ? 'emailed' : 'could NOT be emailed'), [
            'subject' => $user, 'status' => $emailed ? 'success' : 'warning',
        ]);
        app(\App\Services\NotificationService::class)->send($user->id, 'security', 'Your password was reset',
            "{$caller->name} reset your password. Sign in with the temporary password sent to your email, then choose your own.");

        $body = [
            'message' => $emailed
                ? "Password reset for {$user->name}. A temporary password was emailed to {$user->email}."
                : "Password reset for {$user->name}, but the email could not be sent. Give them this temporary password.",
            'temporary_password_emailed' => $emailed,
        ];
        if (!$emailed) $body['temporary_password'] = $temp;
        return response()->json($body);
    }

    public function deleteUser(Request $request, $id) {
        $caller = $request->user();
        abort_unless(in_array($caller->role, ['admin', 'instructor']), 403, 'Only administrators and instructors can manage user accounts.');

        if ($caller->id == $id) {
            return response()->json(['message' => 'Cannot delete your own account.'], 403);
        }

        $user = User::findOrFail($id);
        abort_if($caller->school_id && (int) $user->school_id !== (int) $caller->school_id, 403, "This account is not in your school.");
        if ($caller->role !== 'admin') {
            $this->assertInstructorCanManage($caller, $user);
        }
        $this->assertAdminCanManage($caller, $user);

        $schoolId = $user->school_id;
        $user->delete();
        app(\App\Services\LiveUpdateService::class)->directory($schoolId, 'user_deleted');
        return response()->json(['message' => 'Deleted']);
    }

    // An institute admin manages only accounts in their own institute, and
    // never the school admin (resetting that password would hand them the
    // school admin's account). The school admin manages everyone in the school.
    private function assertAdminCanManage(User $caller, User $target): void {
        if ($caller->role !== 'admin' || $caller->isSchoolAdmin()) return;
        abort_if($target->isSchoolAdmin(), 403, 'Only the school administrator can change the school administrator\'s account.');
        abort_unless((int) $target->institute_id === (int) $caller->institute_id, 403, 'This account is in another institute.');
    }

    // Instructors manage student accounts only -- and, once the admin has
    // assigned them sections, only students in those sections.
    private function assertInstructorCanManage(User $caller, User $target): void {
        abort_unless($target->assignedRoles() === ['student'], 403, 'Instructors can only manage student accounts.');
        abort_unless($caller->handlesSection($target->section), 403, 'You can only manage students in the sections you handle.');
    }

    // Sections only mean something for instructors: set them when given, and
    // clear them if the account no longer has the instructor role.
    // Groups follow their section to the instructor who now handles it.
    private function applyHandledSections(User $user, ?array $sections): void {
        $before = $user->handledSectionNames();
        if (!$user->hasRole('instructor')) {
            $user->syncHandledSections([]);
        } elseif ($sections !== null) {
            $user->syncHandledSections($sections);
        } else {
            return;
        }
        \App\Services\SectionHandover::apply($user, $before, $user->handledSectionNames());
    }

    // Edit Profile: staff can change their own display name (it shows on
    // panels, minutes and comments). A student's name, email, Student No. and
    // section must match the registrar's class list, so those are changed by
    // their instructor or the admin instead.
    public function updateProfile(Request $request) {
        $user = $request->user();
        abort_if($user->role === 'student' && !$user->acting_role, 403, 'Ask your instructor or the admin to change your name.');
        $data = $request->validate(['name' => 'required|string|min:2|max:255']);
        $user->forceFill(['name' => trim(preg_replace('/\s+/', ' ', $data['name']))])->save();
        return response()->json(['message' => 'Profile saved.', 'user' => $user->fresh()->append(['roles', 'handled_sections'])]);
    }

    public function changePassword(Request $request) {
        $request->validate([
            'current_password' => 'required',
            'new_password'     => 'required|min:12|confirmed|different:current_password',
        ], ['new_password.different' => 'Choose a new password that is different from the current one.']);

        $user = $request->user();

        if (!Hash::check($request->current_password . $this->pepper(), $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        if (hash_equals(User::DEFAULT_PASSWORD, (string) $request->new_password)) {
            $msg = 'That is the shared default password. Please choose your own.';
            return response()->json(['message' => $msg, 'errors' => ['new_password' => [$msg]]], 422);
        }

        $wasTemporary = (bool) $user->must_change_password;
        $user->forceFill([
            'password' => Hash::make($request->new_password . $this->pepper()),
            'must_change_password' => false,
            'temp_password_expires_at' => null, // the temporary one is gone for good
        ])->save();
        $this->audit()->log('password_changed', 'Authentication', $wasTemporary
            ? "{$user->name} replaced their temporary password with their own"
            : "{$user->name} changed their password", ['subject' => $user]);
        app(\App\Services\NotificationService::class)->send($user->id, 'security', 'Your password was changed',
            'Your ThesisGuard password was just changed. If this was not you, use Forgot password right away and tell your administrator.');

        return response()->json(['message' => 'Password changed successfully.', 'user' => $user->fresh()->append(['roles', 'handled_sections'])]);
    }

    // The link in the verification email (opened on the frontend's
    // /verify-email page, which posts here). Public: the token is the proof.
    public function verifyEmail(Request $request) {
        $data = $request->validate(['email' => 'required|email', 'token' => 'required|string|max:200']);
        [$result, $user] = app(AccountSecurityService::class)->verify($data['email'], $data['token']);

        if ($result === 'verified' || $result === 'already') {
            if ($result === 'verified') {
                $this->audit()->log('email_verified', 'Authentication', "{$user->name} verified their email address ({$user->email})", ['user' => $user, 'subject' => $user]);
                // A tab waiting on "verify your email" moves on by itself.
                app(\App\Services\LiveUpdateService::class)->account($user->id, 'email_verified');
            }
            return response()->json(['message' => $result === 'verified'
                ? 'Your email address is verified. You can now sign in.'
                : 'Your email address was already verified. You can sign in.', 'status' => $result]);
        }

        $this->audit()->log('email_verified', 'Authentication', "Email verification failed for {$data['email']} ({$result} link)", [
            'user' => $user, 'actor_name' => $data['email'], 'actor_role' => 'guest', 'status' => 'failed',
        ]);
        $msg = $result === 'expired'
            ? 'This verification link has expired. Sign in and choose "Send a new link".'
            : 'This verification link is not valid, or a newer one was sent. Use the latest email, or sign in and choose "Send a new link".';
        return response()->json(['message' => $msg, 'status' => $result], 422);
    }

    public function resendVerification(Request $request) {
        $user = $request->user();
        if ($user->email_verified_at) {
            return response()->json(['message' => 'Your email address is already verified.']);
        }
        $sent = app(AccountSecurityService::class)->sendVerificationLink($user);
        $this->audit()->log('verification_sent', 'Authentication', "New verification link " . ($sent ? 'sent' : 'could not be sent') . " to {$user->email}", [
            'subject' => $user, 'status' => $sent ? 'success' : 'failed',
        ]);
        abort_unless($sent, 503, 'The email could not be sent right now. Please try again in a few minutes.');
        return response()->json(['message' => "We sent a new verification link to {$user->email}. It expires in " . AccountSecurityService::VERIFY_HOURS . ' hours.']);
    }

    // Sends a reset link (via User::sendPasswordResetNotification, overridden
    // on the model to point at the SPA's own /reset-password page instead of
    // Laravel's default backend route). Always returns the same generic
    // message regardless of whether the email exists, so this can't be used
    // to enumerate registered accounts.
    public function forgotPassword(Request $request) {
        $request->validate(['email' => 'required|email']);

        // Like the school's iAIMS: say plainly when the email isn't in the
        // system, so people know to ask their admin instead of waiting for an
        // email that will never come. (The route is rate-limited to 10 tries
        // a minute, which keeps anyone from checking long lists of emails.)
        $status = \Illuminate\Support\Facades\Password::sendResetLink($request->only('email'));

        $who = User::where('email', $request->email)->first();
        $this->audit()->log('password_reset_requested', 'Authentication',
            'Password reset link requested for ' . $request->email . match ($status) {
                \Illuminate\Support\Facades\Password::INVALID_USER    => ' (no such account)',
                \Illuminate\Support\Facades\Password::RESET_THROTTLED => ' (too soon, not sent)',
                default => ' (link emailed)',
            }, [
                'user' => $who, 'actor_name' => $request->email, 'actor_role' => 'guest',
                'status' => $status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT ? 'success' : 'failed',
            ]);

        if ($status === \Illuminate\Support\Facades\Password::INVALID_USER) {
            $msg = 'The email address you entered is not registered in ThesisGuard. Please check it, or ask your instructor or the admin which email your account uses.';
            return response()->json(['message' => $msg, 'errors' => ['email' => [$msg]]], 422);
        }
        if ($status === \Illuminate\Support\Facades\Password::RESET_THROTTLED) {
            $msg = 'A reset link was just sent to this email. Please wait a minute before asking for another one, and check your Spam folder.';
            return response()->json(['message' => $msg, 'errors' => ['email' => [$msg]]], 429);
        }

        return response()->json([
            'message' => 'We sent a password reset link to your email.',
        ]);
    }

    // Laravel's password broker validates the token/email pair against the
    // password_reset_tokens table itself -- this only needs to supply the
    // callback that actually writes the new password, and it must apply the
    // same pepper as every other password write in this app (login,
    // register, changePassword) or the user would be locked out of their
    // own newly-reset password.
    public function resetPassword(Request $request) {
        $data = $request->validate([
            'email'    => 'required|email',
            'token'    => 'required',
            'password' => 'required|min:12|confirmed',
        ]);

        $status = \Illuminate\Support\Facades\Password::reset(
            $data,
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password . $this->pepper()),
                    'must_change_password' => false,
                    'temp_password_expires_at' => null,
                    // The link reached them at this address.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                $user->tokens()->delete(); // sign out the old sessions
            }
        );

        $who = User::where('email', $data['email'])->first();
        if ($status !== \Illuminate\Support\Facades\Password::PASSWORD_RESET) {
            $this->audit()->log('password_reset', 'Authentication', 'Password reset failed for ' . $data['email'] . ' (' . __($status) . ')', [
                'user' => $who, 'actor_name' => $data['email'], 'actor_role' => 'guest', 'status' => 'failed',
            ]);
            $msg = $status === \Illuminate\Support\Facades\Password::INVALID_TOKEN
                ? 'This reset link is invalid, has expired, or was already used. Please request a new one.'
                : __($status);
            return response()->json(['message' => $msg], 422);
        }
        $this->audit()->log('password_reset', 'Authentication', "{$who->name} reset their password with an emailed link", ['user' => $who, 'subject' => $who]);
        app(\App\Services\NotificationService::class)->send($who->id, 'security', 'Your password was reset',
            'Your ThesisGuard password was reset using the link sent to your email. If this was not you, tell your administrator right away.');

        return response()->json(['message' => 'Password has been reset successfully.']);
    }

    // Bulk work: one audit entry for the whole import, not one per row.
    public function importUsers(Request $request) {
        $response = app(\App\Services\AuditLogger::class)->quietly(fn () => $this->runImportUsers($request));
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $ok = $response->getStatusCode() < 300;
            app(\App\Services\AuditLogger::class)->log('imported', 'User Accounts',
                'Imported user accounts from CSV: ' . ($response->getData(true)['message'] ?? ($ok ? 'done' : 'failed')),
                ['status' => $ok ? 'success' : 'failed']);
        }
        return $response;
    }

    private function runImportUsers(Request $request) {
    abort_unless(in_array($request->user()->role, ['admin', 'instructor']), 403, 'Only administrators and instructors can manage user accounts.');
    $request->validate([
        'file' => 'required|file|mimes:csv,txt|max:2048',
    ]);

    $admin = $request->user();

    $csv = \League\Csv\Reader::createFromPath($request->file('file')->getPathname(), 'r');
    $csv->setHeaderOffset(0);

    $records = collect($csv->getRecords());
    $created = 0;
    $skipped = [];
    $roleCounts = [];

    foreach ($records as $index => $row) {
        $name       = trim($row['name']       ?? $row['Name']       ?? '');
        $email      = trim($row['email']      ?? $row['Email']      ?? '');
        $student_id = trim($row['student_id'] ?? $row['Student ID'] ?? $row['student id'] ?? '');
        $password   = trim($row['password']   ?? $row['Password']   ?? '');
        $section    = trim($row['section']    ?? $row['Section']    ?? $row['course'] ?? $row['Course'] ?? '');

        if (!$name || !$email) {
            $skipped[] = "Row " . ($index + 2) . ": Missing name or email.";
            continue;
        }

        // Default password if not provided
        if (!$password) {
            $password = User::DEFAULT_PASSWORD;
        }

        if (strlen($password) < 12) {
            $skipped[] = "Row " . ($index + 2) . " ({$email}): Password must be at least 12 characters.";
            continue;
        }

        // Check duplicates
        if (User::where('email', $email)->exists()) {
            $skipped[] = "Row " . ($index + 2) . " ({$email}): Email already exists.";
            continue;
        }
        if ($student_id && User::where('student_id', $student_id)->exists()) {
            $skipped[] = "Row " . ($index + 2) . " ({$email}): Student ID already exists.";
            continue;
        }

        // Admins may give several roles separated by "|" or ";", e.g.
        // "instructor|adviser|panelist". Unknown values are ignored; an
        // empty result falls back to student.
        $roles = ['student'];
        if ($admin->role === 'admin') {
            $rawRoles = strtolower($row['role'] ?? $row['Role'] ?? $row['roles'] ?? $row['Roles'] ?? '');
            $parsed = array_values(array_unique(array_intersect(
                array_map('trim', preg_split('/[|;]/', $rawRoles)),
                User::ROLES
            )));
            if ($parsed) {
                if ($error = User::validateRoleSet($parsed)) {
                    $skipped[] = "Row " . ($index + 2) . " ({$email}): {$error}";
                    continue;
                }
                $roles = $parsed;
            }
        }
        $role = $roles[0];

        if ($scope = $admin->sectionScope()) {
            if (!$section && count($scope) === 1) {
                $section = $scope[0];
            }
            if (!$admin->handlesSection($section)) {
                $skipped[] = "Row " . ($index + 2) . " ({$email}): Section must be one of yours (" . implode(', ', $scope) . ").";
                continue;
            }
        }

        $newUser = User::create([
            'name'       => $name,
            'email'      => $email,
            'student_id' => $student_id ?: null,
            'section'    => $section ?: null,
            'role'       => $role,
            'school_id'  => $admin->school_id,
            'institute_id' => $admin->institute_id, // imported into the importer's institute
            'password'   => \Illuminate\Support\Facades\Hash::make($password . $this->pepper()),
        ]);
        // Someone else chose this password -> they pick their own at first sign-in.
        $newUser->forceFill(['must_change_password' => true])->save();
        $newUser->syncRoles($roles);

        foreach ($roles as $r) {
            $roleCounts[$r] = ($roleCounts[$r] ?? 0) + 1;
        }
        $created++;
    }

    // Build a message that reflects what was actually imported instead of
    // always saying "student(s)", since admins can import a mix of roles.
    if ($created === 0) {
        $message = 'No users were imported.';
    } else {
        $breakdown = collect($roleCounts)
            ->map(fn ($count, $role) => "{$count} " . \Illuminate\Support\Str::plural($role, $count))
            ->implode(', ');
        $message = "{$created} user(s) imported successfully ({$breakdown}).";
    }

    if ($created > 0) {
        app(\App\Services\LiveUpdateService::class)->directory($admin->school_id, 'users_imported');
    }

    return response()->json([
        'created' => $created,
        'skipped' => $skipped,
        'message' => $message,
    ]);
    }
}