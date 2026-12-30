<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ListUsersRequest;
use App\Http\Resources\UserResource;
use App\Repositories\UserRepository;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    private const PER_PAGE = 20;

    public function index(ListUsersRequest $request, UserRepository $users): AnonymousResourceCollection
    {
        return UserResource::collection(
            $users->paginate(
                $request->validated('search'),
                (int) $request->validated('per_page', self::PER_PAGE),
            )->withQueryString(),
        );
    }
}
