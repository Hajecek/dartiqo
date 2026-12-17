# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 592 files · ~516,446 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6761 nodes · 19048 edges · 264 communities (119 shown, 145 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3896 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `e413e1ce`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- .requireUser
- An
- fantasy/run.php
- TournamentEngine
- DataAdmin
- messages.php
- .all
- safety/run.php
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
- OnlineX01
- Request
- DuelService
- engagement.php
- .content
- .json
- BattleService
- no
- SourceRegistry
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- n
- App\Core\Database
- GameweekEngine
- TournamentRepository
- SafetyShield
- App\Social\Messages\MessageService
- app.js
- f
- TextNormalizer
- jn
- WatchService
- InvalidArgumentException
- .get
- TeamService
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- engine
- .fetchAll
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
- Auth
- ContentSnapshot
- Eo
- SafetyException
- e
- MatchPayload
- NewsArticleWriter
- WatchService
- tournaments/run.php
- Fantasy
- bn
- .present
- FriendDossier
- PlayerXp
- Provider
- SocialService
- Closure
- SecretStore
- DataValidator
- renderRegister
- package.json
- FriendDossier.php
- url
- checkout.js
- ui.php
- RuntimeException
- MessageAttachments
- same
- App\Social\SocialPeople
- .acceptOpponent
- LiveMatchPayload
- StrikeService
- watch.php
- App\Safety\SafetyShield
- PageController
- BattleView
- AvatarAdapter
- b
- Cs
- OpenAiWebSearchProvider
- CareerMigrator
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- Schemas
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- 4. Doménové služby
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
- groups.php
- PdcDataImporter.php
- MatchStats
- DARTIQO FANTASY – architektura
- e
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- Obtížnost kariéry podle úrovně hráče
- .time
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- career.js
- keywords.php
- e2e-api.php
- OpenAiResponsesClient
- applyHit
- announce-local.sh
- board.js
- SocialNotifications
- OnlinePresence
- watch.php
- FantasyController
- data.php
- CareerException
- TournamentEngine.php
- admin/tournament.php
- .fetchAll
- fantasy/admin/sources.php
- .create
- TournamentHub
- .query
- SocialOpponents
- App\Controllers\Api\SafetyController

## God Nodes (most connected - your core abstractions)
1. `Database` - 280 edges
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
- `7. Fáze 1 – Foundation (výsledek)` --references--> `game_open()`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → tests/fantasy/game.php
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php

## Import Cycles
- None detected.

## Communities (264 total, 145 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (130): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+122 more)

### Community 3 - ".requireUser"
Cohesion: 0.04
Nodes (45): ApiController, {closure#1}(), {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}() (+37 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.04
Nodes (21): {closure#15}(), {closure#31}(), {closure#32}(), {closure#38}(), {closure#4}(), {closure#50}(), {closure#51}(), {closure#52}() (+13 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.05
Nodes (7): {closure#1}(), MatchEngine, {closure#1}(), TournamentEngine, TournamentStages, CareerException, Fáze 2 – Playable Career ✅

### Community 7 - "DataAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), FantasyAdminController, {closure#3}(), DataAdmin, {closure#102}(), {closure#103}(), {closure#104}()

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (51): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+43 more)

### Community 9 - ".all"
Cohesion: 0.09
Nodes (31): CareerJson, CareerViews, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+23 more)

### Community 10 - "safety/run.php"
Cohesion: 0.04
Nodes (54): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+46 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.05
Nodes (32): SocialCareerAchievements, SocialMediaStorage, SocialPeople, SocialPhotoStorage, StoryCleaner, CreateContext, {closure#10}(), {closure#11}() (+24 more)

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
Cohesion: 0.09
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}(), {closure#3}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, TournamentPublicController, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.12
Nodes (4): {closure#1}(), {closure#5}(), {closure#6}(), GroupService

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.11
Nodes (3): AbstractCard, CheckoutCard, MatchResultCard

### Community 20 - "MessageService"
Cohesion: 0.05
Nodes (14): {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#62}() (+6 more)

### Community 21 - "OnlineX01"
Cohesion: 0.08
Nodes (13): {closure#3}(), OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness, Rizika a závislosti zjištěné při analýze (+5 more)

### Community 22 - "Request"
Cohesion: 0.07
Nodes (4): CareerController, DeviceController, SocialController, Request

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - ".content"
Cohesion: 0.12
Nodes (3): SocialText, StoryLayers, SocialPostTypes

### Community 26 - ".json"
Cohesion: 0.06
Nodes (7): LiveMatchController, MatchController, GameController, LiveController, View, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 30 - "FantasySettings"
Cohesion: 0.05
Nodes (15): {closure#1}(), {closure#3}(), ClubService, ManagerLevel, GameweekReadiness, UsageMeter, Ledger, FantasySettings (+7 more)

### Community 31 - "TrustCenter"
Cohesion: 0.09
Nodes (3): SafetyAdminController, TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.10
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): {closure#1}(), DecisionEngine, ImageInspector, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.12
Nodes (7): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, GameDate, {closure#57}()

### Community 36 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 37 - "App\Core\Database"
Cohesion: 0.03
Nodes (22): IdempotencyStore, RateLimit, Reports, Geocoder, BudgetExceeded, Cache, Extractor, OpenAiClient (+14 more)

### Community 38 - "GameweekEngine"
Cohesion: 0.05
Nodes (12): {closure#6}(), {closure#3}(), {closure#4}(), {closure#5}(), GameweekEngine, LeaderboardService, {closure#1}(), PriceEngine (+4 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.11
Nodes (5): {closure#1}(), RateLimitedException, {closure#1}(), SafetyShield, RateLimiter

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.09
Nodes (11): {closure#4}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}(), {closure#4}() (+3 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.16
Nodes (47): fantasy_db(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+39 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.09
Nodes (4): WatchMatchCard, WatchProviders, WatchService, {closure#59}()

### Community 47 - "InvalidArgumentException"
Cohesion: 0.06
Nodes (11): {closure#14}(), {closure#28}(), Claims, {closure#1}(), Submissions, Facts, {closure#2}(), {closure#14}() (+3 more)

### Community 48 - ".get"
Cohesion: 0.03
Nodes (14): AbstractType, AchievementType, ChallengeType, FindOpponentType, MatchType, MomentType, PhotoType, PresentContext (+6 more)

### Community 49 - "TeamService"
Cohesion: 0.12
Nodes (9): {closure#2}(), {closure#3}(), Money, {closure#1}(), {closure#3}(), {closure#5}(), {closure#6}(), TeamService (+1 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.07
Nodes (10): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, SourceProvider, {closure#1}(), WebsiteImportProvider (+2 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (29): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+21 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.12
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.07
Nodes (36): {closure#12}(), {closure#13}(), {closure#14}(), {closure#20}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+28 more)

### Community 56 - ".fetchAll"
Cohesion: 0.04
Nodes (13): {closure#1}(), CareerStateReader, {closure#1}(), {closure#3}(), {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine (+5 more)

### Community 57 - ".scan"
Cohesion: 0.21
Nodes (3): ExternalTools, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.06
Nodes (16): {closure#10}(), {closure#11}(), {closure#18}(), {closure#25}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#33}() (+8 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "DuelCard"
Cohesion: 0.10
Nodes (3): DuelCard, DuelChallenges, DuelType

### Community 64 - "seed_world"
Cohesion: 0.17
Nodes (26): FixtureProvider, {closure#44}(), {closure#45}(), {closure#46}(), {closure#47}(), {closure#48}(), {closure#49}(), {closure#53}() (+18 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.09
Nodes (13): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+5 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (13): {closure#3}(), TournamentAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url() (+5 more)

### Community 72 - "Database"
Cohesion: 0.05
Nodes (18): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, FinanceEngine, PlayerProfileFactory, SeasonCloser (+10 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.03
Nodes (13): BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ReporterScoped (+5 more)

### Community 75 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 76 - "SafetyException"
Cohesion: 0.16
Nodes (4): ContentRejectedException, ForbiddenException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.29
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "Fantasy"
Cohesion: 0.04
Nodes (19): {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#4}(), {closure#7}() (+11 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (25): SocialRepository, {closure#12}(), {closure#28}(), SocialService, {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}() (+17 more)

### Community 90 - "SecretStore"
Cohesion: 0.13
Nodes (7): DartConnectApiProvider, SecretStore, {closure#100}(), {closure#101}(), {closure#95}(), {closure#96}(), {closure#97}()

### Community 91 - "DataValidator"
Cohesion: 0.03
Nodes (36): ConflictResolver, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataOrchestrator, DataProvider (+28 more)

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

### Community 98 - "RuntimeException"
Cohesion: 0.17
Nodes (4): BudgetExceeded, ProviderUnavailable, AssertionFailed, {closure#1}()

### Community 100 - "same"
Cohesion: 0.12
Nodes (57): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#17}() (+49 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (12): {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}(), {closure#1}(), {closure#2}(), MessageCards, {closure#1}() (+4 more)

### Community 102 - ".acceptOpponent"
Cohesion: 0.11
Nodes (15): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#215}() (+7 more)

### Community 105 - "watch.php"
Cohesion: 0.09
Nodes (4): {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 108 - "BattleView"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "AvatarAdapter"
Cohesion: 0.14
Nodes (3): AvatarAdapter, SafetyMaintenance, AvatarStorage

### Community 110 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 113 - "CareerMigrator"
Cohesion: 0.27
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}(), {closure#2}(), {closure#3}()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.13
Nodes (28): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+20 more)

### Community 117 - "Schemas"
Cohesion: 0.23
Nodes (6): Schemas, 6. Fáze 0 – Data Feasibility (výsledek), {closure#64}(), {closure#65}(), {closure#66}(), {closure#68}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (6): {closure#2}(), MessageRepository, MessageRules, SocialPush, {closure#15}(), {closure#45}()

### Community 121 - "4. Doménové služby"
Cohesion: 0.09
Nodes (8): JobQueue, JobRunner, {closure#2}(), {closure#6}(), JobScheduler, Clock, 4. Doménové služby, ADR-F10: Server rozhoduje, klient zobrazuje

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "SocialPayload"
Cohesion: 0.04
Nodes (22): SocialPayload, {closure#4}(), PollType, PostType, ThisOrThatType, {closure#104}(), {closure#163}(), {closure#164}() (+14 more)

### Community 134 - "groups.php"
Cohesion: 0.07
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 138 - "DARTIQO FANTASY – architektura"
Cohesion: 0.11
Nodes (18): 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 1. Analýza existujícího projektu, 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa (+10 more)

### Community 139 - "e"
Cohesion: 0.09
Nodes (22): e(), fa_form(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}() (+14 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.13
Nodes (5): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.22
Nodes (4): fa_badge(), fa_check(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "watch.php"
Cohesion: 0.12
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (26): CareerEngine, {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), CalendarEngine, SaveGameEngine (+18 more)

### Community 257 - ".fetchAll"
Cohesion: 0.06
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+1 more)

### Community 259 - ".create"
Cohesion: 0.06
Nodes (20): SocialQuotaExceeded, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+12 more)

### Community 260 - "TournamentHub"
Cohesion: 0.06
Nodes (7): TournamentCard, TournamentType, tournaments_db(), TournamentShare, JobRunner, TournamentHub, {closure#47}()

### Community 261 - ".query"
Cohesion: 0.04
Nodes (26): {closure#10}(), {closure#2}(), {closure#9}(), {closure#1}(), {closure#1}(), {closure#3}(), ProDataImporter, {closure#2}() (+18 more)

### Community 262 - "SocialOpponents"
Cohesion: 0.07
Nodes (10): CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#33}() (+2 more)

### Community 264 - "App\Controllers\Api\SafetyController"
Cohesion: 0.17
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

## Knowledge Gaps
- **145 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `.fetchAll`, `social/run.php`, `.create`, `NewsArticleWriter.php`, `TournamentEngine`, `.query`, `PdcDataImporter.php`, `messages.php`, `SocialOpponents`, `safety/run.php`, `SocialMediaStorage`, `DARTIQO FANTASY – architektura`, `fantasy/run.php`, `PdcDataImporter`, `FriendRepository`, `MatchRepository.php`, `GroupService`, `OnlineX01`, `DuelService`, `engagement.php`, `.json`, `BattleService`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `App\Core\Database`, `SafetyShield`, `SocialNotifications`, `InvalidArgumentException`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `ContentSnapshot`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `SocialService`, `Closure`, `FriendDossier.php`, `App\Social\SocialPeople`, `StrikeService`, `App\Safety\SafetyShield`, `AvatarAdapter`, `CareerException`, `CareerMigrator`, `TournamentEngine.php`, `4. Moduly (`app/Career`)`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `MessageInvites`?**
  _High betweenness centrality (0.155) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `Application`, `.requireUser`, `.json`, `.all`, `safety/run.php`, `PageController`, `SocialController.php`, `Router`, `PdcDataImporter`, `FriendRepository`, `.json`, `MomentRepository`, `TrustCenter`?**
  _High betweenness centrality (0.036) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.019265473345364093 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `TournamentHub`, `same`, `RadarAdmin`, `Database`, `Auth`, `DARTIQO FANTASY – architektura`, `ContentSnapshot`, `safety/run.php`, `AvatarAdapter`, `CareerException`, `tournaments/run.php`, `Request`, `PushService`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.025) - this node is a cross-community bridge._