# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 615 files · ~540,860 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 7089 nodes · 20153 edges · 284 communities (135 shown, 149 thin omitted)
- Extraction: 79% EXTRACTED · 21% INFERRED · 0% AMBIGUOUS · INFERRED: 4156 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `cbfcda72`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- OnlineMatchRepository
- .requireUser
- An
- fantasy/run.php
- TournamentEngine
- .notFound
- messages.php
- .all
- .instance
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- FriendRepository
- GroupService
- va
- AbstractCard
- MessageService
- InvalidArgumentException
- NotificationService
- DuelService
- engagement.php
- SocialPeople
- MatchRepository
- BattleService
- no
- .transaction
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- 1. Výchozí stav projektu (analýza)
- n
- TournamentSettings
- App\Core\Database
- TournamentRepository
- SafetyShield
- App\Social\Messages\MessageService
- app.js
- f
- TextNormalizer
- jn
- WatchService
- .time
- CreateContext
- TeamService
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- engine
- RankingEngine
- .scan
- tn
- rs
- CareerWorldTest.php
- MatchInsights
- PlayerStats
- DuelCard
- seed_world
- SocialService.php
- Application
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
- .json
- CardContext
- RadarAdmin
- Database
- safety/run.php
- .__construct
- Eo
- SafetyException
- e
- LiveMatchPayload
- NewsArticleWriter
- WatchService
- tournaments/run.php
- OpenAiWebSearchProvider
- bn
- .present
- FriendDossier
- PlayerXp
- Request
- SocialService
- Closure
- PageController
- DataValidator
- renderRegister
- package.json
- .now
- url
- checkout.js
- ui.php
- community.php
- .sendToGroup
- same
- App\Social\SocialPeople
- App\Fantasy\Data\FantasyDataCollector
- .lobbyOpponent
- fantasy/admin.php
- SeasonEngine
- App\Safety\SafetyShield
- .social
- BattleView
- MatchEngine
- b
- Cs
- OpenAiWebSearchProvider
- CheckoutSolver
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- Submissions
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- .conversationById
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- MessageInvites
- Router
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- SocialPayload
- helpers.php
- Auth
- AvatarAdapter
- ClubService
- MatchStats
- MessageAttachments
- tournaments/admin/_helpers.php
- StrikeService
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- career_db
- Obtížnost kariéry podle úrovně hráče
- RadarJobs
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- .register
- TournamentHub
- career.js
- keywords.php
- e2e-api.php
- MatchPayload
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- social_db
- app
- watch.php
- .vote
- App\Core\Request
- data.php
- CareerException
- SeasonCalendarImporter
- App\Fantasy\Season\CategoryEngine
- TournamentEngine.php
- admin/tournament.php
- CareerQueries.php
- fantasy/admin/sources.php
- .show
- PdcDataImporter.php
- .fetch
- .fetchAll
- .update
- Career Difficulty Scaling Implementation Plan
- PlayerProfileFactory
- FakeCommunity
- FantasyType

## God Nodes (most connected - your core abstractions)
1. `Database` - 280 edges
2. `Request` - 240 edges
3. `MessageService` - 103 edges
4. `uuid()` - 98 edges
5. `OnlineMatchRepository` - 97 edges
6. `MessageRepository` - 87 edges
7. `f()` - 85 edges
8. `SocialPeople` - 81 edges
9. `SafetyShield` - 79 edges
10. `SocialService` - 78 edges

## Surprising Connections (you probably didn't know these)
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `5a. Data a simulační hodnoty` --references--> `PdcCatalogAdapter`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Import/PdcCatalogAdapter.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php

## Import Cycles
- None detected.

## Communities (284 total, 149 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (117): SocialText, {closure#10}(), {closure#103}(), {closure#104}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}() (+109 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.10
Nodes (4): {closure#2}(), {closure#3}(), OnlineMatchRepository, {closure#2}()

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (34): {closure#5}(), SocialGroupsController, {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+26 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (40): {closure#35}(), {closure#46}(), AssertionFailed, {closure#1}(), {closure#100}(), {closure#11}(), {closure#15}(), {closure#16}() (+32 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (3): {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - ".notFound"
Cohesion: 0.06
Nodes (9): {closure#3}(), {closure#3}(), DataAdmin, {closure#6}(), {closure#8}(), GameAdmin, {closure#3}(), {closure#103}() (+1 more)

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (54): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+46 more)

### Community 9 - ".all"
Cohesion: 0.10
Nodes (27): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+19 more)

### Community 10 - ".instance"
Cohesion: 0.10
Nodes (17): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}() (+9 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (32): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, load_env_file() (+24 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.08
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, WorldGenerator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.08
Nodes (4): FriendController, PeopleController, FriendController, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.12
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (14): {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}(), {closure#19}() (+6 more)

### Community 22 - "NotificationService"
Cohesion: 0.05
Nodes (10): {closure#1}(), ClubProfiles, Community, DartiqoCommunity, NotificationService, {closure#1}(), {closure#6}(), NotificationSweep (+2 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (10): {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#33}(), {closure#8}(), {closure#9}() (+2 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (21): SocialNotifications, SocialPeople, StoryLayers, SocialPostTypes, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+13 more)

### Community 26 - "MatchRepository"
Cohesion: 0.06
Nodes (8): DeviceController, LiveMatchController, MatchController, GameController, LiveController, TournamentPublicController, View, MatchRepository

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".transaction"
Cohesion: 0.06
Nodes (10): {closure#1}(), {closure#3}(), {closure#5}(), LeagueService, {closure#7}(), {closure#5}(), FantasyException, {closure#33}() (+2 more)

### Community 30 - "FantasySettings"
Cohesion: 0.13
Nodes (4): BudgetExceeded, ProviderUnavailable, UsageMeter, FantasySettings

### Community 31 - "TrustCenter"
Cohesion: 0.16
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.08
Nodes (9): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, record_challenge_match(), {closure#188}(), {closure#189}() (+1 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.10
Nodes (19): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 5a. Data a simulační hodnoty, 7. Provoz, Dartiqo Career – architektura, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`) (+11 more)

### Community 36 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (14): BudgetExceeded, OpenAiClient, ProviderRegistry, ApifyProvider, ManualImportProvider, PosterVisionProvider, Provider, SearchProvider (+6 more)

### Community 38 - "App\Core\Database"
Cohesion: 0.03
Nodes (21): GameweekReadiness, {closure#1}(), MatchContract, {closure#1}(), {closure#8}(), Fantasy, {closure#6}(), GameweekEngine (+13 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (7): AccountActions, {closure#1}(), RateLimitedException, SafetyMaintenance, {closure#1}(), SafetyShield, RateLimiter

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.08
Nodes (13): {closure#2}(), {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+5 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.22
Nodes (33): {closure#15}(), {closure#24}(), {closure#17}(), {closure#26}(), {closure#33}(), {closure#37}(), {closure#38}(), notes() (+25 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - ".time"
Cohesion: 0.09
Nodes (8): {closure#14}(), {closure#1}(), Notifier, Facts, {closure#2}(), {closure#14}(), {closure#15}(), {closure#17}()

### Community 48 - "CreateContext"
Cohesion: 0.04
Nodes (16): {closure#31}(), AbstractType, AchievementType, ChallengeType, CreateContext, FindOpponentType, MatchType, MomentType (+8 more)

### Community 49 - "TeamService"
Cohesion: 0.07
Nodes (17): {closure#10}(), {closure#2}(), Ledger, {closure#3}(), {closure#4}(), {closure#1}(), PlayerMarket, {closure#2}() (+9 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (14): Cache, DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+6 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (34): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#23}() (+26 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.14
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.09
Nodes (28): CareerMigrator, {closure#12}(), {closure#2}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}() (+20 more)

### Community 56 - "RankingEngine"
Cohesion: 0.07
Nodes (10): CareerChronicle, CareerRules, CareerWorld, FinanceEngine, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine (+2 more)

### Community 57 - ".scan"
Cohesion: 0.14
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (16): {closure#13}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#23}() (+8 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "DuelCard"
Cohesion: 0.09
Nodes (3): DuelCard, DuelChallenges, DuelType

### Community 64 - "seed_world"
Cohesion: 0.14
Nodes (37): FixtureProvider, fantasy_db(), {closure#11}(), {closure#10}(), {closure#102}(), {closure#23}(), {closure#25}(), {closure#28}() (+29 more)

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (4): {closure#5}(), {closure#9}(), QuizType, VotingType

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.22
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - ".json"
Cohesion: 0.08
Nodes (9): ApiController, AuthController, OnlineMatchController, RankedController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController (+1 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "Database"
Cohesion: 0.04
Nodes (7): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository, BioAdapter, ProfileAdapter, ProfileNameAdapter

### Community 73 - "safety/run.php"
Cohesion: 0.06
Nodes (29): check(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#14}(), {closure#16}(), {closure#26}(), {closure#3}() (+21 more)

### Community 74 - ".__construct"
Cohesion: 0.06
Nodes (7): CommentAdapter, ContentAdapter, PostAdapter, StoryAdapter, OpenAiTranscriber, Quarantine, Co se kontroluje

### Community 75 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 76 - "SafetyException"
Cohesion: 0.15
Nodes (4): ContentRejectedException, ForbiddenException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.08
Nodes (24): e(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}() (+16 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.07
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (44): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+36 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.04
Nodes (23): ConflictResolver, DartConnectApiProvider, DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, SecretStore, 11. Datové zdroje a automatický engine (fáze 2) (+15 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "Request"
Cohesion: 0.07
Nodes (3): CareerController, SocialController, Request

### Community 88 - "SocialService"
Cohesion: 0.06
Nodes (14): {closure#28}(), SocialService, {closure#35}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#179}() (+6 more)

### Community 91 - "DataValidator"
Cohesion: 0.04
Nodes (22): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataOrchestrator, DataProvider, DataValidator (+14 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".now"
Cohesion: 0.09
Nodes (6): JobQueue, JobRunner, {closure#2}(), {closure#6}(), JobScheduler, {closure#1}()

### Community 95 - "url"
Cohesion: 0.21
Nodes (17): authShell(), brand(), cta(), field(), footer(), gameCards(), games(), home() (+9 more)

### Community 96 - "checkout.js"
Cohesion: 0.27
Nodes (16): canFinish(), checkoutableLeaves(), checkoutAlternatives(), checkoutRoute(), checkoutSetup(), computeRoute(), findScoringPath(), insurance() (+8 more)

### Community 97 - "ui.php"
Cohesion: 0.15
Nodes (11): dartiqo_bars(), dartiqo_empty_page(), dartiqo_empty_panel(), dartiqo_i(), dartiqo_icon(), dartiqo_icons(), dartiqo_line(), dartiqo_ring() (+3 more)

### Community 98 - "community.php"
Cohesion: 0.08
Nodes (34): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+26 more)

### Community 100 - "same"
Cohesion: 0.12
Nodes (29): {closure#1}(), {closure#10}(), {closure#11}(), {closure#15}(), {closure#18}(), {closure#19}(), {closure#21}(), {closure#31}() (+21 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (4): {closure#1}(), MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Fantasy\Data\FantasyDataCollector"
Cohesion: 0.11
Nodes (7): {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 103 - ".lobbyOpponent"
Cohesion: 0.07
Nodes (27): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+19 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (27): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+19 more)

### Community 105 - "SeasonEngine"
Cohesion: 0.06
Nodes (18): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+10 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.08
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - ".social"
Cohesion: 0.13
Nodes (11): {closure#6}(), {closure#7}(), KeywordRepository, ReportService, {closure#27}(), {closure#28}(), {closure#29}(), {closure#54}() (+3 more)

### Community 108 - "BattleView"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 110 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 112 - "OpenAiWebSearchProvider"
Cohesion: 0.07
Nodes (27): 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa (+19 more)

### Community 113 - "CheckoutSolver"
Cohesion: 0.12
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.09
Nodes (47): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+39 more)

### Community 117 - "Submissions"
Cohesion: 0.13
Nodes (4): {closure#22}(), Comments, Submissions, RateLimit

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (6): MessageRepository, MessageRules, SocialPush, {closure#15}(), {closure#45}(), {closure#72}()

### Community 121 - ".conversationById"
Cohesion: 0.12
Nodes (5): MessageReactions, {closure#31}(), {closure#32}(), {closure#59}(), {closure#62}()

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "SocialPayload"
Cohesion: 0.07
Nodes (5): SocialPayload, {closure#4}(), PollType, ThisOrThatType, {closure#50}()

### Community 133 - "helpers.php"
Cohesion: 0.47
Nodes (4): asset(), auth(), bot_photo(), url()

### Community 136 - "ClubService"
Cohesion: 0.20
Nodes (4): {closure#1}(), {closure#3}(), ClubService, ManagerLevel

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.12
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "StrikeService"
Cohesion: 0.09
Nodes (3): AuditLog, ContentSnapshot, StrikeService

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.14
Nodes (5): PdcCatalogAdapter, PdcDataImporter, {closure#58}(), {closure#59}(), {closure#60}()

### Community 144 - "career_db"
Cohesion: 0.12
Nodes (36): career_db(), advanceUntilType(), {closure#13}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#20}(), {closure#28}() (+28 more)

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.17
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 153 - "TournamentHub"
Cohesion: 0.06
Nodes (8): TournamentCard, TournamentType, tournaments_db(), TournamentShare, Geocoder, JobRunner, Audit, TournamentHub

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 163 - "ProDataImporter"
Cohesion: 0.11
Nodes (8): {closure#2}(), {closure#3}(), {closure#2}(), ProDataImporter, {closure#2}(), {closure#1}(), {closure#3}(), {closure#1}()

### Community 171 - "social_db"
Cohesion: 0.32
Nodes (10): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}() (+2 more)

### Community 173 - "app"
Cohesion: 0.16
Nodes (4): FantasyAdminController, SafetyAdminController, app(), tsc_here()

### Community 234 - "watch.php"
Cohesion: 0.04
Nodes (6): CheckoutCard, {closure#20}(), {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 236 - ".vote"
Cohesion: 0.13
Nodes (13): {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}(), {closure#35}() (+5 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (21): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+13 more)

### Community 240 - "SeasonCalendarImporter"
Cohesion: 0.27
Nodes (3): {closure#1}(), SeasonCalendarImporter, Herní kola z kalendáře

### Community 257 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 259 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 261 - ".fetch"
Cohesion: 0.04
Nodes (28): {closure#1}(), {closure#2}(), {closure#2}(), MessageAdapter, ReporterScoped, BlockService, {closure#3}(), {closure#1}() (+20 more)

### Community 262 - ".fetchAll"
Cohesion: 0.05
Nodes (10): CareerPhotos, CareerQueries, {closure#7}(), {closure#5}(), {closure#3}(), {closure#4}(), GameweekCatalog, SocialRepository (+2 more)

### Community 264 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (6): {closure#2}(), CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

## Knowledge Gaps
- **149 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `CareerQueries.php`, `OnlineMatchRepository`, `social/run.php`, `PdcDataImporter.php`, `.fetch`, `.fetchAll`, `TournamentEngine`, `messages.php`, `fantasy/run.php`, `PlayerProfileFactory`, `MatchStats`, `AvatarAdapter`, `StrikeService`, `SocialMediaStorage`, `DeterministicRandom`, `PdcDataImporter`, `FriendRepository`, `InvalidArgumentException`, `DuelService`, `engagement.php`, `SocialPeople`, `MatchRepository`, `BattleService`, `.transaction`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `ProDataImporter`, `1. Výchozí stav projektu (analýza)`, `App\Core\Database`, `SafetyShield`, `PushService`, `engine`, `RankingEngine`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `.json`, `.__construct`, `NewsArticleWriter`, `WatchService`, `FriendDossier`, `PlayerXp`, `Closure`, `App\Social\SocialPeople`, `SeasonEngine`, `watch.php`, `App\Safety\SafetyShield`, `.social`, `MatchEngine`, `DateTimeImmutable`, `CareerException`, `OpenAiWebSearchProvider`, `TournamentEngine.php`, `4. Moduly (`app/Career`)`, `.conversationById`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `MessageInvites`?**
  _High betweenness centrality (0.197) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `career_db()` connect `career_db` to `1. Výchozí stav projektu (analýza)`, `same`, `helpers.php`, `App\Core\Database`, `.all`, `SeasonEngine`, `SocialController.php`, `app`, `PdcDataImporter`, `4. Moduly (`app/Career`)`, `engine`, `CareerWorldTest.php`?**
  _High betweenness centrality (0.033) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02045157068062827 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `RankedLeagues`, `Application`, `.requireUser`, `.json`, `PageController`, `.update`, `.all`, `.instance`, `SocialController.php`, `app`, `CareerException`, `FriendRepository`, `PdcDataImporter`, `InvalidArgumentException`, `.register`, `MatchRepository`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.032) - this node is a cross-community bridge._