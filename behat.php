<?php

declare(strict_types=1);

use App\Tests\Application\ChangeLapsContext;
use App\Tests\Application\ChangeTrailContext;
use App\Tests\Application\ChangeTripContext;
use App\Tests\Application\ClipsContext;
use App\Tests\Application\CreateTrailContext;
use App\Tests\Application\CreateTripContext;
use App\Tests\Application\FillPlanContext;
use App\Tests\Application\FindLapsContext;
use App\Tests\Application\HubContext;
use App\Tests\Application\LakeOnSiteContext;
use App\Tests\Application\LakesOnSiteContext;
use App\Tests\Application\LapsContext;
use App\Tests\Application\PhotosContext;
use App\Tests\Application\PlanDaysContext;
use App\Tests\Application\PlanPlacesContext;
use App\Tests\Application\PlanTripContext;
use App\Tests\Application\PreviewContext;
use App\Tests\Application\PublicPlansContext;
use App\Tests\Application\SaveLakeContext;
use App\Tests\Application\SharedPlanContext;
use App\Tests\Application\SharingContext;
use App\Tests\Application\ShowAdventuresContext;
use App\Tests\Application\ShowLakesContext;
use App\Tests\Application\ShowTrailContext;
use App\Tests\Application\ShowTripContext;
use App\Tests\Application\ShowTripsContext;
use App\Tests\Application\ShowYearContext;
use App\Tests\Application\SiteContext;
use App\Tests\Application\WalksContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then those of the use cases. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            HubContext::class,
            PlanTripContext::class,
            PlanDaysContext::class,
            PlanPlacesContext::class,
            ShowYearContext::class,
            FillPlanContext::class,
            PublicPlansContext::class,
            CreateTripContext::class,
            ShowTripContext::class,
            ShowTripsContext::class,
            ChangeTripContext::class,
            PhotosContext::class,
            SharingContext::class,
            SharedPlanContext::class,
            ClipsContext::class,
            WalksContext::class,
            CreateTrailContext::class,
            ShowTrailContext::class,
            ChangeTrailContext::class,
            ShowAdventuresContext::class,
            LapsContext::class,
            ShowLakesContext::class,
            FindLapsContext::class,
            SaveLakeContext::class,
            ChangeLapsContext::class,
            SiteContext::class,
            LakeOnSiteContext::class,
            LakesOnSiteContext::class,
            PreviewContext::class,
        ),
    ),
);
