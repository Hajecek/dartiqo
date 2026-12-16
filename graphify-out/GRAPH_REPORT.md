# Graph Report - cheap  (2026-12-17)

## Corpus Check
- 503 files · ~431,661 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5802 nodes · 15858 edges · 251 communities (114 shown, 137 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3097 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `fac1cc17`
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
- .vote
- messages.php
- SocialPush
- .social
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- .header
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
- career_db
- SafetyController
- TrustCenter
- SocialChallenges
- RankedLeagues
- DecisionEngine
- SeasonEngine
- .json
- ProviderUnavailable
- .input
- TournamentRepository
- SafetyShield
- MessageRepository
- app.js
- .lobbyOpponent
- TextNormalizer
- jn
- n
- CareerQueries
- PresentContext
- AbstractCard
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
- .instance
- CardContext
- RadarAdmin
- Eo
- Auth
- App\Safety\SafetyShield
- b
- SafetyException
- e
- TournamentHub
- NewsArticleWriter
- WatchService
- tournaments/run.php
- App\Core\Database
- bn
- .present
- FriendDossier
- PlayerXp
- SafetyAdminController
- SocialService
- GroupService
- .conversationById
- Closure
- renderRegister
- package.json
- url
- checkout.js
- ui.php
- SocialOpponents
- MessageAttachments
- FriendNotifier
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
- .all
- PdcDataImporter
- Notifier
- ranked-ui.php
- CareerDiagnostics
- .canMessage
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
- .edit
- Submissions
- .sendToGroup
- PresentContext
- StoryLayers.php
- App\Controllers\Api\MatchController
- MomentPayload
- e
- BlockService
- career/_helpers.php
- app-nav.php
- SocialNotifications
- TournamentCard
- Obtížnost kariéry podle úrovně hráče
- .time
- .view
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentEngine.php
- .register
- career.js
- keywords.php
- e2e-api.php
- AvatarAdapter
- applyHit
- CareerCalibration
- announce-local.sh
- board.js
- AchievementType
- .update
- CheckoutCoach
- .show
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
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Testy` --references--> `FakeModeration`  [INFERRED]
  docs/SAFETY_SHIELD.md → tests/safety/FakeModeration.php
- `1. Výchozí stav projektu (analýza)` --references--> `Database`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Core/Database.php

## Import Cycles
- None detected.

## Communities (251 total, 137 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (97): {closure#10}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}() (+89 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.09
Nodes (4): {closure#2}(), {closure#3}(), OnlineMatchRepository, {closure#2}()

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (6): ApiController, SocialController, SocialGroupsController, SocialMessagesController, SocialWatchController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (18): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+10 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (5): {closure#1}(), FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - ".vote"
Cohesion: 0.08
Nodes (19): load_env_file(), {closure#10}(), {closure#101}(), {closure#275}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}() (+11 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (47): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+39 more)

### Community 10 - ".social"
Cohesion: 0.22
Nodes (4): {closure#6}(), {closure#7}(), KeywordRepository, AuditLog

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (28): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, {closure#11}() (+20 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.06
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.09
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`)

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (14): SocialRepository, {closure#12}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+6 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (14): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}() (+6 more)

### Community 21 - "MatchEngine"
Cohesion: 0.06
Nodes (20): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 7. Provoz, Dartiqo Career – architektura, Dartiqo Career – roadmapa (+12 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (26): check(), {closure#1}(), {closure#26}(), {closure#37}(), {closure#38}(), {closure#39}(), {closure#40}(), {closure#41}() (+18 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (10): {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#33}(), {closure#8}(), {closure#9}() (+2 more)

### Community 25 - "SocialPeople"
Cohesion: 0.12
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 26 - "MatchRepository"
Cohesion: 0.07
Nodes (5): LiveController, {closure#1}(), {closure#3}(), MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "career_db"
Cohesion: 0.11
Nodes (41): career_db(), advanceUntilType(), {closure#10}(), {closure#17}(), {closure#37}(), {closure#45}(), {closure#58}(), {closure#59}() (+33 more)

### Community 30 - "SafetyController"
Cohesion: 0.16
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "DecisionEngine"
Cohesion: 0.14
Nodes (3): {closure#1}(), DecisionEngine, Severity

### Community 35 - "SeasonEngine"
Cohesion: 0.07
Nodes (16): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+8 more)

### Community 36 - ".json"
Cohesion: 0.10
Nodes (4): AuthController, MatchController, OnlineMatchController, RankedController

### Community 37 - "ProviderUnavailable"
Cohesion: 0.04
Nodes (11): Cache, OpenAiClient, ProviderRegistry, ApifyProvider, ManualImportProvider, PosterVisionProvider, Provider, SerpAPIProvider (+3 more)

### Community 38 - ".input"
Cohesion: 0.07
Nodes (47): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#11}(), {closure#12}() (+39 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (8): {closure#1}(), Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, Text, TournamentRepository

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (7): {closure#1}(), ReportService, SafetyMaintenance, SafetyShield, RateLimiter, {closure#27}(), {closure#28}()

### Community 41 - "MessageRepository"
Cohesion: 0.05
Nodes (15): {closure#2}(), {closure#4}(), MessageRepository, {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+7 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.06
Nodes (28): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+20 more)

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
Cohesion: 0.05
Nodes (11): AbstractType, CreateContext, DuelType, MatchType, PhotoType, PostType, SocialPostType, TextType (+3 more)

### Community 49 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (11): DiscoveryResult, Extractor, HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider, RSSImportProvider, SearchProvider (+3 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.04
Nodes (44): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+36 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.17
Nodes (3): {closure#37}(), FcmTokenRepository, PushService

### Community 55 - "engine"
Cohesion: 0.09
Nodes (46): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#18}() (+38 more)

### Community 56 - ".fetchAll"
Cohesion: 0.10
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scanVideo"
Cohesion: 0.16
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.06
Nodes (19): {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}() (+11 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 65 - "SocialService.php"
Cohesion: 0.07
Nodes (3): {closure#4}(), {closure#5}(), {closure#9}()

### Community 66 - "Application"
Cohesion: 0.06
Nodes (3): Application, Router, ADR‑1: Oddělená databáze `dartiqo_carreer`

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.17
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - ".instance"
Cohesion: 0.09
Nodes (16): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), AccountActions, AppealService (+8 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.09
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.04
Nodes (10): BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter, ContentSnapshot (+2 more)

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "SafetyException"
Cohesion: 0.19
Nodes (3): RateLimitedException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.12
Nodes (11): {closure#1}(), tsc_chart(), tsc_detail(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat(), tsc_state() (+3 more)

### Community 78 - "TournamentHub"
Cohesion: 0.11
Nodes (3): TournamentPublicController, JobRunner, TournamentHub

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.10
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "App\Core\Database"
Cohesion: 0.06
Nodes (8): {closure#22}(), Comments, Reports, Geocoder, QueryPlanner, Regions, Audit, RateLimit

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.08
Nodes (12): SocialNotFound, {closure#28}(), SocialService, {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), {closure#35}() (+4 more)

### Community 89 - "GroupService"
Cohesion: 0.13
Nodes (4): {closure#1}(), {closure#5}(), {closure#6}(), GroupService

### Community 90 - ".conversationById"
Cohesion: 0.13
Nodes (5): MessageReactions, {closure#31}(), {closure#32}(), {closure#59}(), {closure#62}()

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

### Community 98 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (4): MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.07
Nodes (11): {closure#8}(), {closure#9}(), SettingsEditor, ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable (+3 more)

### Community 105 - "groups.php"
Cohesion: 0.03
Nodes (12): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#11}() (+4 more)

### Community 106 - "Database"
Cohesion: 0.09
Nodes (7): CareerChronicle, CareerRules, DartiqoStatsReader, WorldGenerator, Database, ApiTokenRepository, MessageInvites

### Community 107 - ".all"
Cohesion: 0.07
Nodes (7): CareerController, DeviceController, CareerController, PageController, Request, app(), tsc_here()

### Community 108 - "BattleView"
Cohesion: 0.12
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "PlayerProfileFactory"
Cohesion: 0.15
Nodes (11): PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app (+3 more)

### Community 112 - "CareerMigrator"
Cohesion: 0.23
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "WatchProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.05
Nodes (6): {closure#1}(), CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider, SafeHttp, {closure#30}()

### Community 115 - ".all"
Cohesion: 0.12
Nodes (29): CareerJson, CareerViews, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+21 more)

### Community 116 - "PdcDataImporter"
Cohesion: 0.10
Nodes (6): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, PdcDatasetValidator, 5a. Data a simulační hodnoty

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 121 - ".fetch"
Cohesion: 0.05
Nodes (20): {closure#2}(), MessageAdapter, ReporterScoped, SafetySettings, {closure#1}(), {closure#3}(), SpamGuard, StrikeService (+12 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.08
Nodes (6): MomentController, MomentRepository, FileResponse, MomentStorage, {closure#31}(), MomentType

### Community 128 - "UserRepository"
Cohesion: 0.10
Nodes (4): PeopleController, View, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 134 - ".sendToGroup"
Cohesion: 0.14
Nodes (3): CheckoutCard, MessageCard, {closure#20}()

### Community 135 - "PresentContext"
Cohesion: 0.11
Nodes (3): PresentContext, QuizType, VotingType

### Community 139 - "e"
Cohesion: 0.10
Nodes (17): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_btn() (+9 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 144 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#47}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - ".time"
Cohesion: 0.13
Nodes (3): {closure#1}(), RadarJobs, SourceCatalog

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 151 - "TournamentEngine.php"
Cohesion: 0.08
Nodes (4): {closure#4}(), SeasonCloser, {closure#7}(), {closure#8}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "CheckoutCoach"
Cohesion: 0.12
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 235 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

## Knowledge Gaps
- **137 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `SocialPush`, `.social`, `SocialMediaStorage`, `BlockService`, `DeterministicRandom`, `SocialNotifications`, `SocialRepository`, `FriendRepository`, `.view`, `MatchEngine`, `TournamentEngine.php`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `SafetyController`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `AvatarAdapter`, `CareerCalibration`, `SeasonEngine`, `SafetyShield`, `CareerQueries`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `App\Safety\SafetyShield`, `SafetyException`, `NewsArticleWriter`, `App\Core\Database`, `FriendDossier`, `PlayerXp`, `.conversationById`, `Closure`, `FriendDossier.php`, `SocialOpponents`, `FriendNotifier`, `App\Social\SocialPeople`, `OpenAiModeration`, `groups.php`, `PlayerProfileFactory`, `CareerMigrator`, `PdcDataImporter`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.184) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `UserRepository`, `OnlineMatchRepository`, `.requireUser`, `.fetchAll`, `App\Controllers\Api\MatchController`, `SocialController.php`, `.header`, `FriendRepository`, `.register`, `MatchRepository`, `RankedLeagues`, `.json`, `.input`, `.update`, `Application`, `.instance`, `SafetyAdminController`, `FriendNotifier`, `Database`, `.all`, `MomentRepository`?**
  _High betweenness centrality (0.064) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02402336619204089 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `.input`, `OpenAiModeration`, `SafetyShield`, `Auth`, `Database`, `.all`, `MomentPayload`, `TournamentHub`, `tournaments/run.php`, `MatchEngine`, `safety/run.php`, `career_db`?**
  _High betweenness centrality (0.039) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.09302325581395349 - nodes in this community are weakly interconnected._