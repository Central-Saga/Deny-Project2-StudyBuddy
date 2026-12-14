<?php

namespace App\Providers;

use App\Contracts\IdempotencyStoreInterface;
use App\Repositories\Contracts\BuddyRepositoryInterface;
use App\Repositories\Contracts\GroupRepositoryInterface;
use App\Repositories\Contracts\MaterialRepositoryInterface;
use App\Repositories\Contracts\QuizRepositoryInterface;
use App\Repositories\Contracts\TutoringRepositoryInterface;
use App\Repositories\Eloquent\BuddyRepository;
use App\Repositories\Eloquent\GroupRepository;
use App\Repositories\Eloquent\MaterialRepository;
use App\Repositories\Eloquent\QuizRepository;
use App\Repositories\Eloquent\TutoringRepository;
use App\Services\AdminDashboardService;
use App\Services\AdminGroupService;
use App\Services\AdminMaterialReportService;
use App\Services\AdminQuizService;
use App\Services\AdminTutorService;
use App\Services\AdminUserService;
use App\Services\AuditTrailService;
use App\Services\AuthService;
use App\Services\BuddyService;
use App\Services\GroupService;
use App\Services\HealthCheckService;
use App\Services\Idempotency\EloquentIdempotencyStore;
use App\Services\MaterialService;
use App\Services\NotificationService;
use App\Services\PrivateFileService;
use App\Services\ProfileService;
use App\Services\QuizService;
use App\Services\SessionParticipantService;
use App\Services\StudySessionService;
use App\Services\SubjectService;
use App\Services\TutoringReviewService;
use App\Services\TutoringService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Explicit interface-to-implementation bindings for dependency injection.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        BuddyRepositoryInterface::class => BuddyRepository::class,
        GroupRepositoryInterface::class => GroupRepository::class,
        MaterialRepositoryInterface::class => MaterialRepository::class,
        QuizRepositoryInterface::class => QuizRepository::class,
        TutoringRepositoryInterface::class => TutoringRepository::class,
    ];

    /**
     * @var array<class-string, class-string>
     */
    public array $singletons = [
        AuthService::class => AuthService::class,
        ProfileService::class => ProfileService::class,
        NotificationService::class => NotificationService::class,
        SubjectService::class => SubjectService::class,
        AdminDashboardService::class => AdminDashboardService::class,
        AdminUserService::class => AdminUserService::class,
        AuditTrailService::class => AuditTrailService::class,
        BuddyService::class => BuddyService::class,
        GroupService::class => GroupService::class,
        HealthCheckService::class => HealthCheckService::class,
        AdminGroupService::class => AdminGroupService::class,
        StudySessionService::class => StudySessionService::class,
        SessionParticipantService::class => SessionParticipantService::class,
        MaterialService::class => MaterialService::class,
        PrivateFileService::class => PrivateFileService::class,
        AdminMaterialReportService::class => AdminMaterialReportService::class,
        QuizService::class => QuizService::class,
        AdminQuizService::class => AdminQuizService::class,
        TutoringService::class => TutoringService::class,
        TutoringReviewService::class => TutoringReviewService::class,
        AdminTutorService::class => AdminTutorService::class,
    ];

    public function register(): void
    {
        $this->app->bind(
            IdempotencyStoreInterface::class,
            EloquentIdempotencyStore::class
        );
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
