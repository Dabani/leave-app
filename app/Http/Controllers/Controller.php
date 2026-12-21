<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // Laravel 11 removed the trait from the skeleton; without it every call to
    // $this->authorize() (e.g. LeaveCommentController) ended in a 500 error.
    use AuthorizesRequests;
}
