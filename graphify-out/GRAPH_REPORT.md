# Graph Report - turnaje-org  (2026-12-17)

## Corpus Check
- 501 files · ~429,961 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5768 nodes · 15792 edges · 250 communities (108 shown, 142 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3099 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `a1cd550e`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- OnlineMatchRepository
- .requireUser
- An
- .fetchAll
- TournamentEngine
- .create
- messages.php
- Request
- .social
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- SocialService
- SocialRepository
- va
- FriendRepository
- MessageService
- MatchEngine
- safety/run.php
- DuelService
- engagement.php
- SocialPeople
- MatchRepository
- BattleService
- no
- same
- groups.php
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- .json
- ProviderUnavailable
- .input
- App\Core\Database
- SafetyShield
- MessageRepository
- app.js
- .lobbyOpponent
- TextNormalizer
- jn
- n
- CareerQueries
- PresentContext
- PdcDatasetValidator
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- engine
- .fetchAll
- .scanVideo
- tn
- rs
- CareerWorldTest.php
- MatchInsights
- PlayerStats
- DuelCard
- SocialPayload
- SocialService.php
- Application
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
- AbstractCard
- CardContext
- RadarAdmin
- Eo
- Auth
- App\Safety\SafetyShield
- b
- ModerationState
- e
- DuelType
- NewsArticleWriter
- WatchService
- tournaments/run.php
- Facts
- bn
- .present
- FriendDossier
- PlayerXp
- app
- .comment
- PlayerProfileFactory
- QuizType
- Closure
- renderRegister
- package.json
- url
- checkout.js
- ui.php
- .get
- MessageAttachments
- App\Social\Messages\MessageService
- App\Social\SocialPeople
- OpenAiModeration
- LiveMatchPayload
- MatchPayload
- groups.php
- Database
- .all
- BattleView
- PlayerProfileFactory
- ChallengeType
- Cs
- CareerMigrator
- WatchProvider
- TurnajeOrgProvider
- career_db
- PdcDataImporter
- MomentType
- ranked-ui.php
- CareerDiagnostics
- Career Difficulty Scaling Implementation Plan
- .fetch
- intro
- En
- MomentRepository
- TrustCenter.php
- FindOpponentType
- ThisOrThatType
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- SafetyController
- Notifier
- InvalidArgumentException
- PostType
- OnlineX01
- e
- BlockService
- career/_helpers.php
- app-nav.php
- .joinChallenge
- TournamentCard
- Obtížnost kariéry podle úrovně hráče
- .time
- App\Repositories\OnlineMatchRepository
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentEngine.php
- .register
- career.js
- keywords.php
- e2e-api.php
- web.php
- applyHit
- Router
- announce-local.sh
- board.js
- SocialNotifications
- .update
- CheckoutCoach
- Dartiqo Career – roadmapa
- admin/tournament.php

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `MessageService` - 103 edges
4. `uuid()` - 98 edges
5. `OnlineMatchRepository` - 97 edges
6. `MessageRepository` - 87 edges
7. `SocialPeople` - 81 edges
8. `SafetyShield` - 79 edges
9. `SocialService` - 78 edges
10. `engine()` - 76 edges

## Surprising Connections (you probably didn't know these)
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `Testy` --references--> `FakeModeration`  [INFERRED]
  docs/SAFETY_SHIELD.md → tests/safety/FakeModeration.php
- `1. Výchozí stav projektu (analýza)` --references--> `Database`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Core/Database.php
- `4. Moduly (`app/Career`)` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php

## Import Cycles
- None detected.

## Communities (250 total, 142 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (95): {closure#10}(), {closure#101}(), {closure#103}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}() (+87 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (6): ApiController, SocialController, SocialGroupsController, SocialMessagesController, SocialWatchController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.06
Nodes (20): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+12 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.09
Nodes (3): {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - ".create"
Cohesion: 0.05
Nodes (21): SocialQuotaExceeded, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+13 more)

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (55): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#24}() (+47 more)

### Community 9 - "Request"
Cohesion: 0.11
Nodes (5): AuthController, DeviceController, LiveMatchController, PageController, Request

### Community 10 - ".social"
Cohesion: 0.19
Nodes (8): {closure#6}(), {closure#7}(), KeywordRepository, AuditLog, {closure#54}(), {closure#55}(), {closure#56}(), {closure#57}()

### Community 11 - "SocialMediaStorage"
Cohesion: 0.09
Nodes (9): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, CreateContext, load_env_file() (+1 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (51): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+43 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "SocialService"
Cohesion: 0.09
Nodes (10): {closure#12}(), {closure#28}(), SocialService, {closure#10}(), {closure#34}(), {closure#66}(), {closure#67}(), {closure#68}() (+2 more)

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (14): SocialOpponents, SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+6 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.07
Nodes (6): FriendController, FriendController, GameController, View, FriendRepository, FriendNotifier

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (9): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+1 more)

### Community 22 - "safety/run.php"
Cohesion: 0.04
Nodes (40): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), AccountActions (+32 more)

### Community 23 - "DuelService"
Cohesion: 0.12
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.12
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "same"
Cohesion: 0.10
Nodes (40): advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+32 more)

### Community 30 - "groups.php"
Cohesion: 0.04
Nodes (12): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+4 more)

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.12
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.06
Nodes (16): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+8 more)

### Community 36 - ".json"
Cohesion: 0.14
Nodes (3): MatchController, OnlineMatchController, RankedController

### Community 37 - "ProviderUnavailable"
Cohesion: 0.04
Nodes (11): BudgetExceeded, OpenAiClient, ProviderRegistry, ApifyProvider, ManualImportProvider, PosterVisionProvider, Provider, SearchProvider (+3 more)

### Community 38 - ".input"
Cohesion: 0.07
Nodes (42): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#11}(), {closure#12}() (+34 more)

### Community 39 - "App\Core\Database"
Cohesion: 0.05
Nodes (11): Geocoder, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, QueryPlanner, SourceCatalog, Audit (+3 more)

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (7): ReportService, SafetyMaintenance, SafetyShield, RateLimiter, {closure#27}(), {closure#28}(), {closure#29}()

### Community 41 - "MessageRepository"
Cohesion: 0.05
Nodes (5): MessageRepository, MessageRules, SocialPush, {closure#45}(), {closure#63}()

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.04
Nodes (52): SocialText, {closure#30}(), {closure#31}(), {closure#5}(), {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}() (+44 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 47 - "CareerQueries"
Cohesion: 0.08
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+1 more)

### Community 48 - "PresentContext"
Cohesion: 0.07
Nodes (5): AbstractType, PhotoType, PresentContext, SocialPostType, VotingType

### Community 50 - "DiscoveryResult"
Cohesion: 0.04
Nodes (14): Cache, DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+6 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (36): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+28 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 55 - "engine"
Cohesion: 0.12
Nodes (23): {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#32}() (+15 more)

### Community 56 - ".fetchAll"
Cohesion: 0.08
Nodes (6): {closure#1}(), CareerStateReader, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scanVideo"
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
Nodes (17): {closure#13}(), {closure#14}(), {closure#15}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#24}() (+9 more)

### Community 62 - "PlayerStats"
Cohesion: 0.12
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "SocialPayload"
Cohesion: 0.12
Nodes (3): SocialPayload, {closure#4}(), {closure#50}()

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.20
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - "AbstractCard"
Cohesion: 0.09
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 71 - "RadarAdmin"
Cohesion: 0.05
Nodes (14): {closure#14}(), {closure#3}(), TournamentAdminController, TournamentPublicController, tournaments_db(), {closure#4}(), RadarAdmin, JobRunner (+6 more)

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (11): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+3 more)

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "ModerationState"
Cohesion: 0.08
Nodes (6): {closure#5}(), {closure#1}(), RateLimitedException, RestrictedException, SafetyException, ModerationState

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.10
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 81 - "tournaments/run.php"
Cohesion: 0.11
Nodes (39): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+31 more)

### Community 82 - "Facts"
Cohesion: 0.07
Nodes (9): ForbiddenException, {closure#1}(), Submissions, Deduplicator, Facts, Text, {closure#14}(), {closure#15}() (+1 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "app"
Cohesion: 0.13
Nodes (7): CareerController, SafetyAdminController, app(), asset(), auth(), bot_photo(), url()

### Community 88 - ".comment"
Cohesion: 0.09
Nodes (16): {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}(), {closure#32}(), {closure#35}(), uuid(), {closure#106}() (+8 more)

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.09
Nodes (8): CareerChronicle, {closure#4}(), CareerRules, CareerWorld, FinanceEngine, SeasonCloser, {closure#7}(), WorldGenerator

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 95 - "url"
Cohesion: 0.21
Nodes (17): authShell(), brand(), cta(), field(), footer(), gameCards(), games(), home() (+9 more)

### Community 96 - "checkout.js"
Cohesion: 0.27
Nodes (16): canFinish(), checkoutableLeaves(), checkoutAlternatives(), checkoutRoute(), checkoutSetup(), computeRoute(), findScoringPath(), insurance() (+8 more)

### Community 97 - "ui.php"
Cohesion: 0.15
Nodes (11): dartiqo_bars(), dartiqo_empty_page(), dartiqo_empty_panel(), dartiqo_i(), dartiqo_icon(), dartiqo_icons(), dartiqo_line(), dartiqo_ring() (+3 more)

### Community 98 - ".get"
Cohesion: 0.10
Nodes (5): AchievementType, PollType, TextType, {closure#5}(), {closure#40}()

### Community 100 - "App\Social\Messages\MessageService"
Cohesion: 0.07
Nodes (17): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}() (+9 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.06
Nodes (10): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, {closure#1}(), Testy, FakeModeration (+2 more)

### Community 105 - "groups.php"
Cohesion: 0.07
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 106 - "Database"
Cohesion: 0.09
Nodes (6): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository, {closure#2}(), {closure#3}()

### Community 107 - ".all"
Cohesion: 0.07
Nodes (29): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+21 more)

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (6): {closure#2}(), CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

### Community 112 - "CareerMigrator"
Cohesion: 0.23
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "WatchProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 115 - "career_db"
Cohesion: 0.16
Nodes (24): career_db(), {closure#28}(), {closure#29}(), {closure#37}(), {closure#38}(), {closure#44}(), {closure#45}(), {closure#7}() (+16 more)

### Community 116 - "PdcDataImporter"
Cohesion: 0.09
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 121 - ".fetch"
Cohesion: 0.06
Nodes (23): {closure#1}(), {closure#3}(), MessageAdapter, ReporterScoped, {closure#3}(), StrikeService, {closure#1}(), {closure#2}() (+15 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (4): MomentController, MomentRepository, MomentPayload, MomentStorage

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 134 - "SafetyController"
Cohesion: 0.16
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 139 - "e"
Cohesion: 0.10
Nodes (17): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_btn() (+9 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - ".joinChallenge"
Cohesion: 0.18
Nodes (8): {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#162}(), {closure#179}(), {closure#186}(), {closure#187}()

### Community 144 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#39}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - ".time"
Cohesion: 0.13
Nodes (3): {closure#1}(), RadarJobs, Regions

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "CheckoutCoach"
Cohesion: 0.11
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 242 - "Dartiqo Career – roadmapa"
Cohesion: 0.13
Nodes (13): Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness, Rizika a závislosti zjištěné při analýze (+5 more)

## Knowledge Gaps
- **142 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `SafetyController`, `InvalidArgumentException`, `.create`, `.social`, `OnlineX01`, `BlockService`, `SocialMediaStorage`, `SocialRepository`, `FriendRepository`, `App\Repositories\OnlineMatchRepository`, `MatchEngine`, `safety/run.php`, `TournamentEngine.php`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `groups.php`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `Router`, `App\Core\Database`, `SafetyShield`, `SocialNotifications`, `CareerQueries`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `App\Safety\SafetyShield`, `ModerationState`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `PlayerProfileFactory`, `Closure`, `FriendDossier.php`, `MessageAttachments`, `App\Social\SocialPeople`, `OpenAiModeration`, `PlayerProfileFactory`, `CareerMigrator`, `PdcDataImporter`, `MomentType`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.227) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `.requireUser`, `MatchStats`, `.fetchAll`, `OnlineX01`, `SocialController.php`, `FriendRepository`, `safety/run.php`, `.register`, `MatchRepository`, `web.php`, `RankedLeagues`, `Router`, `.json`, `.input`, `.update`, `Application`, `app`, `Database`, `.all`, `MomentRepository`?**
  _High betweenness centrality (0.050) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.024390243902439025 - nodes in this community are weakly interconnected._
- **Why does `e()` connect `e` to `ui.php`, `Application`, `app-career.php`, `public/dashboard.php`, `career/_helpers.php`, `app-nav.php`, `e`, `admin/tournament.php`, `app-statistics.php`, `safety/settings.php`, `app`, `keywords.php`?**
  _High betweenness centrality (0.037) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.11097560975609756 - nodes in this community are weakly interconnected._