# Graph Report - tournament-hub  (2026-12-16)

## Corpus Check
- 500 files · ~427,632 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5734 nodes · 15712 edges · 257 communities (110 shown, 147 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3080 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `adac86fc`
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
- StoryService
- messages.php
- Request
- .instance
- CreateContext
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
- career_db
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
- UserRepository
- App\Safety\SafetyShield
- b
- InvalidArgumentException
- e
- AbstractType
- NewsArticleWriter
- WatchService
- tournaments/run.php
- Facts
- bn
- .present
- FriendDossier
- PlayerXp
- .transaction
- .vote
- PlayerProfileFactory
- QuizType
- Closure
- renderRegister
- package.json
- url
- checkout.js
- ui.php
- AchievementType
- MessageAttachments
- App\Social\Messages\MessageService
- MessageCards
- OpenAiModeration
- LiveMatchPayload
- MatchPayload
- MessageCard
- Database
- .all
- BattleView
- .edit
- ChallengeType
- Cs
- CareerMigrator
- WatchProvider
- MomentStorage
- PdcCatalogAdapter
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
- Text
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- .canMessage
- DuelRepository
- StoryLayers.php
- CreateContext
- e
- Submissions
- career/_helpers.php
- app-nav.php
- App\Social\Messages\MessageService
- TournamentCard
- Obtížnost kariéry podle úrovně hráče
- .time
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentEngine.php
- BattleRepository
- career.js
- keywords.php
- e2e-api.php
- AvatarAdapter
- applyHit
- throws
- announce-local.sh
- board.js
- CheckoutSolver
- MomentPayload
- CheckoutCoach
- BattleCard
- StatsCard
- MessageInvites
- .show
- MatchResultCard
- SystemEventCard
- Dartiqo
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
- `1. Výchozí stav projektu (analýza)` --references--> `Application`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Core/Application.php
- `ADR‑1: Oddělená databáze `dartiqo_carreer`` --references--> `career_db()`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Support/helpers.php

## Import Cycles
- None detected.

## Communities (257 total, 147 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.03
Nodes (84): {closure#10}(), {closure#103}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}(), {closure#114}() (+76 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.10
Nodes (3): {closure#3}(), OnlineMatchRepository, {closure#2}()

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (5): SocialController, SocialGroupsController, SocialMessagesController, SocialWatchController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (18): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+10 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.10
Nodes (3): {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - "StoryService"
Cohesion: 0.13
Nodes (10): StoryService, {closure#271}(), {closure#272}(), {closure#273}(), {closure#274}(), {closure#275}(), {closure#276}(), {closure#277}() (+2 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (52): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+44 more)

### Community 9 - "Request"
Cohesion: 0.08
Nodes (5): CareerController, CareerController, PageController, Request, app()

### Community 10 - ".instance"
Cohesion: 0.10
Nodes (20): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+12 more)

### Community 11 - "CreateContext"
Cohesion: 0.05
Nodes (18): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, StoryRepository, {closure#11}(), {closure#12}(), {closure#17}() (+10 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`), {closure#1}()

### Community 16 - "SocialService"
Cohesion: 0.07
Nodes (14): {closure#28}(), SocialService, {closure#35}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#34}(), {closure#37}() (+6 more)

### Community 17 - "SocialRepository"
Cohesion: 0.05
Nodes (13): SocialRepository, {closure#12}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+5 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.07
Nodes (7): FriendController, PeopleController, {closure#15}(), FriendController, TournamentPublicController, View, FriendRepository

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (9): {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}(), {closure#48}() (+1 more)

### Community 21 - "MatchEngine"
Cohesion: 0.07
Nodes (17): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura (+9 more)

### Community 22 - "safety/run.php"
Cohesion: 0.05
Nodes (33): SettingsEditor, check(), {closure#1}(), {closure#14}(), {closure#16}(), {closure#2}(), {closure#26}(), {closure#3}() (+25 more)

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.11
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 26 - "MatchRepository"
Cohesion: 0.07
Nodes (7): AuthController, LiveMatchController, MatchController, GameController, LiveController, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "career_db"
Cohesion: 0.14
Nodes (48): career_db(), {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#21}() (+40 more)

### Community 30 - "groups.php"
Cohesion: 0.03
Nodes (12): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#20}() (+4 more)

### Community 31 - "TrustCenter"
Cohesion: 0.11
Nodes (3): SafetyAdminController, TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.11
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): AuditLog, {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.07
Nodes (16): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+8 more)

### Community 36 - ".json"
Cohesion: 0.09
Nodes (8): ApiController, DeviceController, OnlineMatchController, RankedController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 37 - "ProviderUnavailable"
Cohesion: 0.03
Nodes (15): Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, ManualImportProvider, OpenAIWebSearchProvider (+7 more)

### Community 38 - ".input"
Cohesion: 0.07
Nodes (48): {closure#1}(), {closure#10}(), {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#11}() (+40 more)

### Community 39 - "App\Core\Database"
Cohesion: 0.04
Nodes (15): tournaments_db(), Notifier, Reports, Distance, Geocoder, ImportPipeline, VerificationEngine, JobRunner (+7 more)

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (7): AccountActions, SafetyMaintenance, {closure#1}(), SafetyShield, RateLimiter, {closure#27}(), {closure#28}()

### Community 41 - "MessageRepository"
Cohesion: 0.07
Nodes (5): MessageRepository, {closure#7}(), SocialPush, {closure#15}(), {closure#59}()

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.06
Nodes (33): {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#179}(), {closure#202}(), {closure#203}(), {closure#204}() (+25 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.09
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 47 - "CareerQueries"
Cohesion: 0.05
Nodes (11): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+3 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (12): Deduplicator, DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, SearchProvider, SourceProvider, {closure#1}() (+4 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.06
Nodes (20): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#3}(), {closure#31}(), {closure#34}(), {closure#35}() (+12 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.17
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.08
Nodes (32): {closure#12}(), {closure#13}(), {closure#14}(), {closure#20}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+24 more)

### Community 56 - ".fetchAll"
Cohesion: 0.09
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
Nodes (17): {closure#10}(), {closure#14}(), {closure#15}(), {closure#18}(), {closure#19}(), {closure#23}(), {closure#26}(), {closure#27}() (+9 more)

### Community 64 - "SocialPayload"
Cohesion: 0.12
Nodes (3): SocialPayload, {closure#4}(), PollType

### Community 66 - "Application"
Cohesion: 0.07
Nodes (3): Application, Router, ADR‑1: Oddělená databáze `dartiqo_carreer`

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.15
Nodes (11): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+3 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#36}(), {closure#37}(), {closure#38}()

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 73 - "UserRepository"
Cohesion: 0.07
Nodes (5): AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (12): BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ReporterScoped (+4 more)

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "InvalidArgumentException"
Cohesion: 0.10
Nodes (4): {closure#5}(), {closure#1}(), ModerationState, SocialQuotaExceeded

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 78 - "AbstractType"
Cohesion: 0.08
Nodes (7): AbstractType, DuelType, MatchType, PhotoType, TextType, {closure#5}(), {closure#34}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.12
Nodes (33): Engagement, ImportContext, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+25 more)

### Community 82 - "Facts"
Cohesion: 0.08
Nodes (9): ForbiddenException, Claims, {closure#1}(), Preferences, Facts, {closure#14}(), {closure#15}(), {closure#16}() (+1 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - ".transaction"
Cohesion: 0.11
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 88 - ".vote"
Cohesion: 0.10
Nodes (17): {closure#10}(), {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}() (+9 more)

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.07
Nodes (13): CareerCalibration, {closure#1}(), CareerChronicle, {closure#4}(), CareerRules, CareerWorld, FinanceEngine, PlayerProfileFactory (+5 more)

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

### Community 100 - "App\Social\Messages\MessageService"
Cohesion: 0.09
Nodes (13): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#17}(), {closure#18}() (+5 more)

### Community 101 - "MessageCards"
Cohesion: 0.12
Nodes (3): MessageCards, {closure#1}(), {closure#14}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 106 - "Database"
Cohesion: 0.07
Nodes (4): Database, ApiTokenRepository, FcmTokenRepository, SocialNotifications

### Community 107 - ".all"
Cohesion: 0.09
Nodes (40): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+32 more)

### Community 109 - ".edit"
Cohesion: 0.08
Nodes (18): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+10 more)

### Community 112 - "CareerMigrator"
Cohesion: 0.16
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "WatchProvider"
Cohesion: 0.07
Nodes (5): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}()

### Community 114 - "MomentStorage"
Cohesion: 0.08
Nodes (4): RateLimitedException, RestrictedException, SafetyException, MomentStorage

### Community 116 - "PdcDataImporter"
Cohesion: 0.17
Nodes (3): {closure#1}(), {closure#4}(), PdcDataImporter

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.22
Nodes (3): CareerDiagnostics, {closure#30}(), {closure#62}()

### Community 120 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 121 - ".fetch"
Cohesion: 0.06
Nodes (18): {closure#2}(), {closure#1}(), {closure#1}(), {closure#3}(), {closure#3}(), StrikeService, {closure#1}(), {closure#2}() (+10 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.24
Nodes (3): MomentController, MomentRepository, FileResponse

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 134 - ".canMessage"
Cohesion: 0.12
Nodes (3): MessageRules, {closure#45}(), {closure#63}()

### Community 137 - "CreateContext"
Cohesion: 0.10
Nodes (4): CreateContext, PostType, SocialPostType, {closure#234}()

### Community 139 - "e"
Cohesion: 0.10
Nodes (18): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_ago() (+10 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "App\Social\Messages\MessageService"
Cohesion: 0.10
Nodes (3): {closure#1}(), {closure#2}(), {closure#6}()

### Community 144 - "TournamentCard"
Cohesion: 0.14
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#33}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 163 - "throws"
Cohesion: 0.19
Nodes (11): advanceUntilType(), {closure#1}(), {closure#19}(), {closure#31}(), {closure#39}(), {closure#51}(), {closure#13}(), {closure#28}() (+3 more)

### Community 234 - "CheckoutCoach"
Cohesion: 0.14
Nodes (4): {closure#4}(), {closure#1}(), CheckoutCoach, {closure#14}()

### Community 239 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 242 - "Dartiqo"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

## Knowledge Gaps
- **147 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `DuelRepository`, `.instance`, `CreateContext`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `safety/run.php`, `TournamentEngine.php`, `DuelService`, `BattleRepository`, `MatchRepository`, `BattleService`, `engagement.php`, `SocialPeople`, `groups.php`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `AvatarAdapter`, `SeasonEngine`, `SafetySettings`, `.json`, `App\Core\Database`, `SafetyShield`, `CareerQueries`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `UserRepository`, `App\Safety\SafetyShield`, `InvalidArgumentException`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `.transaction`, `PlayerProfileFactory`, `Closure`, `FriendDossier.php`, `MessageCards`, `OpenAiModeration`, `App\Social\Messages\Battles\BattleRepository`, `StatsCard`, `MessageInvites`, `CareerMigrator`, `WatchProvider`, `MomentStorage`, `PdcDataImporter`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.218) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `throws`, `.input`, `App\Core\Database`, `SafetyShield`, `UserRepository`, `Database`, `Request`, `MomentPayload`, `CareerMigrator`, `tournaments/run.php`, `MatchEngine`, `safety/run.php`, `groups.php`?**
  _High betweenness centrality (0.065) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.026490066225165563 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `RankedLeagues`, `Application`, `.requireUser`, `.json`, `.fetchAll`, `.input`, `SafetyShield`, `UserRepository`, `.instance`, `.all`, `SocialController.php`, `FriendRepository`, `MatchRepository`, `MomentRepository`, `TrustCenter`?**
  _High betweenness centrality (0.059) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.0963265306122449 - nodes in this community are weakly interconnected._