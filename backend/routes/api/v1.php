<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\Instructor;
use App\Http\Controllers\Api\V1\LessonCompletionController;
use App\Http\Controllers\Api\V1\LessonController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserRoleController;
use App\Http\Middleware\EnsureGuestSession;
use App\Http\Middleware\EnsureSameUser;
use Illuminate\Support\Facades\Route;

// Version 1 routes: "/api/v1" prefix, "api.v1." names.

Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
    // These three tell the frontend who is logged in, so they cannot depend on
    // whom it shows.
    Route::middleware(EnsureGuestSession::class)->withoutMiddleware(EnsureSameUser::class)->group(function (): void {
        Route::post('register', 'register')->middleware('throttle:register')->name('register');
        Route::post('login', 'login')->middleware('throttle:login')->name('login');
    });

    Route::post('logout', 'logout')->middleware('auth:web')->name('logout');
    Route::get('me', 'me')->middleware('auth:sanctum')
        ->withoutMiddleware(EnsureSameUser::class)->name('me');
});

// Open to everyone. LessonPolicy decides who can read a lesson.
Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('courses/{slug}', [CourseController::class, 'show'])->name('courses.show');
Route::get('lessons/{lesson}', [LessonController::class, 'show'])->whereNumber('lesson')->name('lessons.show');

// Students only, each with their own enrollments and progress.
Route::controller(EnrollmentController::class)->middleware('auth:sanctum')->group(function (): void {
    Route::get('courses/{slug}/enrollment', 'status')->name('courses.enrollment.show');
    Route::post('courses/{slug}/enrollment', 'store')->name('courses.enrollment.store');
    Route::delete('courses/{slug}/enrollment', 'destroy')->name('courses.enrollment.destroy');
    Route::get('me/enrollments', 'index')->name('me.enrollments.index');
    Route::get('me/enrollments/{enrollment}', 'show')->whereNumber('enrollment')->name('me.enrollments.show');
});
Route::controller(LessonCompletionController::class)
    ->prefix('lessons/{lesson}/completion')->name('lessons.completion.')
    ->middleware('auth:sanctum')->whereNumber('lesson')
    ->group(function (): void {
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
    });

// Instructors only, each with their own courses.
Route::prefix('instructor')->name('instructor.')->middleware('auth:sanctum')->group(function (): void {
    Route::controller(Instructor\CourseController::class)
        ->prefix('courses')->name('courses.')->whereNumber('course')
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('{course}', 'show')->name('show');
            Route::patch('{course}', 'update')->name('update');
            Route::delete('{course}', 'destroy')->name('destroy');
            Route::post('{course}/publish', 'publish')->name('publish');
            Route::post('{course}/archive', 'archive')->name('archive');
        });

    Route::controller(Instructor\SectionController::class)
        ->name('sections.')->whereNumber(['course', 'section'])
        ->group(function (): void {
            Route::post('courses/{course}/sections', 'store')->name('store');
            Route::put('courses/{course}/sections/order', 'reorder')->name('reorder');
            Route::patch('sections/{section}', 'update')->name('update');
            Route::delete('sections/{section}', 'destroy')->name('destroy');
        });

    Route::controller(Instructor\LessonController::class)
        ->name('lessons.')->whereNumber(['section', 'lesson'])
        ->group(function (): void {
            Route::post('sections/{section}/lessons', 'store')->name('store');
            Route::put('sections/{section}/lessons/order', 'reorder')->name('reorder');
            Route::patch('lessons/{lesson}', 'update')->name('update');
            Route::delete('lessons/{lesson}', 'destroy')->name('destroy');
        });
});

// Admins only. Permissions are checked in the policies.
Route::prefix('admin')->name('admin.')->middleware('auth:sanctum')->group(function (): void {
    Route::controller(Admin\CategoryController::class)
        ->prefix('categories')->name('categories.')->whereNumber('category')
        ->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::patch('{category}', 'update')->name('update');
            Route::delete('{category}', 'destroy')->name('destroy');
        });

    Route::controller(Admin\CourseController::class)
        ->prefix('courses')->name('courses.')->whereNumber('course')
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{course}', 'show')->name('show');
            Route::post('{course}/archive', 'archive')->name('archive');
            Route::post('{course}/restore', 'restore')->name('restore');
        });
});

// Admins only. Permissions are checked in UserPolicy.
Route::prefix('users')->name('users.')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/', [UserController::class, 'index'])->name('index');

    Route::controller(UserRoleController::class)->whereNumber('user')->group(function (): void {
        Route::put('{user}/roles/{role}', 'update')->name('roles.update');
        Route::delete('{user}/roles/{role}', 'destroy')->name('roles.destroy');
    });
});
