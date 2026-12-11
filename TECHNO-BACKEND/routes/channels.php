<?php

use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Everyone in a school: "these kinds of data changed, refetch" signals
// (SchoolActivity). Carries no data, only type names -- each page refetches
// through its own permission-checked endpoint.
Broadcast::channel('School.{id}', function ($user, $id) {
    return $user->school_id && (int) $user->school_id === (int) $id;
});

// A school's admins and instructors: live refresh of User Accounts and the
// Class Roster when accounts are created/edited/enrolled. Checks the ACTIVE
// role, so a faculty member switched to panelist stops receiving these.
Broadcast::channel('School.{id}.staff', function ($user, $id) {
    return (int) $user->school_id === (int) $id
        && in_array($user->role, ['admin', 'instructor'], true);
});

// A school's administrators: "a new audit-trail entry exists" (only an id;
// the Activity Logs page refetches through ActivityLogController). Checks
// the ACTIVE role, like the staff channel.
Broadcast::channel('School.{id}.audit', function ($user, $id) {
    return (int) $user->school_id === (int) $id && $user->role === 'admin';
});

// Everyone with access to a project (members, adviser, instructor, assigned
// panelists, admin -- same rule DocumentController uses for every read) can
// listen for live updates on it: new/resolved comments, status changes,
// new document versions, evaluation submissions.
Broadcast::channel('Project.{id}', function ($user, $id) {
    return DocumentController::userCanAccessProject($user, $id);
});
