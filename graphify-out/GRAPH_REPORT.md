# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 592 files · ~516,581 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6762 nodes · 19038 edges · 280 communities (128 shown, 152 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3876 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `2f3f2f06`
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
- DataAdmin
- messages.php
- .all
- safety/run.php
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- VisitSimulator
- FriendRepository
- GroupService
- va
- AbstractCard
- MessageService
- OnlineX01
- Request
- DuelService
- engagement.php
- SocialPeople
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
- safety/run.php
- ContentSnapshot
- Eo
- SafetyException
- e
- LiveMatchPayload
- NewsArticleWriter
- WatchService
- tournaments/run.php
- Fantasy
- bn
- .present
- FriendDossier
- PlayerXp
- f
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
- .sendToGroup
- same
- App\Social\SocialPeople
- .acceptOpponent
- .lobbyOpponent
- GameweekEngine
- SocialPush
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
- 2. Rozhodnutí (ADR)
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
- app
- groups.php
- RotationEngine
- PdcDataImporter.php
- MatchStats
- DARTIQO FANTASY – architektura
- e
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- career_db
- Obtížnost kariéry podle úrovně hráče
- .time
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- .edit
- TournamentHub
- career.js
- keywords.php
- e2e-api.php
- OpenAiResponsesClient
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- SocialNotifications
- OnlinePresence
- watch.php
- ImportContext
- FantasyController
- data.php
- CareerException
- Claims
- DeterministicRandom
- TournamentEngine.php
- admin/tournament.php
- CareerQueries.php
- fantasy/admin/sources.php
- CsoTerminovkaProvider
- TournamentHub
- .query
- SocialOpponents
- App\Controllers\Api\SafetyController
- Notifier
- .generate
- .float
- MatchSimulator
- StatsCard
- DuelType
- Dartiqo
- 12. Herní jádro, ekonomika a bodování (fáze 3–4)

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
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php

## Import Cycles
- None detected.

## Communities (280 total, 152 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (106): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+98 more)

### Community 3 - ".requireUser"
Cohesion: 0.04
Nodes (44): {closure#1}(), {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}() (+36 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (6): {closure#31}(), {closure#32}(), {closure#38}(), {closure#59}(), {closure#87}(), fx_event()

### Community 6 - "TournamentEngine"
Cohesion: 0.04
Nodes (12): CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, FinanceEngine, MatchEngine, {closure#1}(), SeasonCloser (+4 more)

### Community 7 - "DataAdmin"
Cohesion: 0.09
Nodes (6): {closure#3}(), FantasyAdminController, DataAdmin, {closure#102}(), {closure#103}(), {closure#104}()

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (49): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+41 more)

### Community 9 - ".all"
Cohesion: 0.09
Nodes (31): CareerJson, CareerViews, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+23 more)

### Community 10 - "safety/run.php"
Cohesion: 0.07
Nodes (26): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+18 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (35): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, StoryRepository, StoryService, {closure#10}(), {closure#14}() (+27 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 16 - "FriendRepository"
Cohesion: 0.08
Nodes (5): FriendController, FriendController, TournamentPublicController, View, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.13
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.08
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (7): {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#63}()

### Community 22 - "Request"
Cohesion: 0.07
Nodes (3): CareerController, SocialController, Request

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.12
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 26 - ".json"
Cohesion: 0.06
Nodes (9): ApiController, AuthController, DeviceController, LiveMatchController, MatchController, PeopleController, GameController, LiveController (+1 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "SourceRegistry"
Cohesion: 0.10
Nodes (6): DataOrchestrator, SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 31 - "TrustCenter"
Cohesion: 0.10
Nodes (3): SafetyAdminController, TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.11
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.06
Nodes (24): CalendarEngine, {closure#4}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, GameDate (+16 more)

### Community 36 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.05
Nodes (10): Cache, Extractor, OpenAiClient, ProviderRegistry, FacebookDiscoveryProvider, OpenAIWebSearchProvider, PosterVisionProvider, QueryPlanner (+2 more)

### Community 38 - "App\Core\Database"
Cohesion: 0.04
Nodes (17): {closure#3}(), DataCache, MatchContract, {closure#1}(), {closure#4}(), LeaderboardService, {closure#1}(), PriceEngine (+9 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (7): Deduplicator, {closure#1}(), ImportPipeline, VerificationEngine, SourceCatalog, Text, TournamentRepository

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (5): AccountActions, AuditLog, {closure#1}(), SafetyShield, StrikeService

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.09
Nodes (12): {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}() (+4 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.26
Nodes (25): {closure#10}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}() (+17 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - ".time"
Cohesion: 0.13
Nodes (4): {closure#14}(), Submissions, Facts, {closure#2}()

### Community 48 - ".get"
Cohesion: 0.02
Nodes (20): SocialQuotaExceeded, {closure#31}(), AbstractType, AchievementType, ChallengeType, CreateContext, FindOpponentType, MatchType (+12 more)

### Community 49 - "TeamService"
Cohesion: 0.10
Nodes (12): {closure#2}(), Ledger, {closure#3}(), SeasonService, Money, {closure#1}(), {closure#5}(), {closure#6}() (+4 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.03
Nodes (18): DiscoveryResult, {closure#1}(), HtmlText, ApifyProvider, CalendarImportProvider, ListingProvider, ManualImportProvider, Provider (+10 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (30): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+22 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.12
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.10
Nodes (26): {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#32}() (+18 more)

### Community 56 - ".fetchAll"
Cohesion: 0.05
Nodes (12): CareerPhotos, CareerQueries, {closure#7}(), CareerStateReader, {closure#1}(), {closure#3}(), {closure#5}(), {closure#2}() (+4 more)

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
Nodes (14): {closure#11}(), {closure#14}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#24}(), {closure#25}() (+6 more)

### Community 64 - "seed_world"
Cohesion: 0.17
Nodes (25): FixtureProvider, {closure#44}(), {closure#45}(), {closure#46}(), {closure#47}(), {closure#48}(), {closure#49}(), {closure#53}() (+17 more)

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (3): {closure#12}(), {closure#9}(), SocialPostTypes

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.18
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.11
Nodes (3): {closure#3}(), {closure#4}(), RadarAdmin

### Community 72 - "Database"
Cohesion: 0.08
Nodes (4): DartiqoStatsReader, Database, ApiTokenRepository, {closure#3}()

### Community 73 - "safety/run.php"
Cohesion: 0.05
Nodes (28): check(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#26}(), {closure#37}(), {closure#38}(), {closure#39}() (+20 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.03
Nodes (12): BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ReporterScoped (+4 more)

### Community 75 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 76 - "SafetyException"
Cohesion: 0.10
Nodes (7): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException, {closure#1}(), RateLimiter

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.07
Nodes (5): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#18}(), {closure#19}() (+35 more)

### Community 82 - "Fantasy"
Cohesion: 0.04
Nodes (19): {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#4}(), {closure#7}(), {closure#8}() (+11 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "f"
Cohesion: 0.14
Nodes (39): fantasy_db(), {closure#11}(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#23}() (+31 more)

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (23): SocialRepository, {closure#28}(), SocialService, {closure#35}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}() (+15 more)

### Community 90 - "SecretStore"
Cohesion: 0.13
Nodes (7): DartConnectApiProvider, SecretStore, {closure#100}(), {closure#101}(), {closure#95}(), {closure#96}(), {closure#97}()

### Community 91 - "DataValidator"
Cohesion: 0.04
Nodes (26): JobQueue, ConflictResolver, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider (+18 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - "FriendDossier.php"
Cohesion: 0.08
Nodes (4): {closure#3}(), {closure#2}(), Clock, {closure#1}()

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
Cohesion: 0.11
Nodes (5): BudgetExceeded, ProviderUnavailable, BudgetExceeded, Regions, {closure#1}()

### Community 100 - "same"
Cohesion: 0.11
Nodes (42): {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+34 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (12): {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}(), {closure#1}(), {closure#2}(), MessageCards, {closure#1}() (+4 more)

### Community 102 - ".acceptOpponent"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 103 - ".lobbyOpponent"
Cohesion: 0.07
Nodes (27): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+19 more)

### Community 104 - "GameweekEngine"
Cohesion: 0.16
Nodes (4): GameweekReadiness, {closure#3}(), {closure#5}(), GameweekEngine

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.07
Nodes (9): SettingsEditor, ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration (+1 more)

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
Cohesion: 0.24
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}(), {closure#2}(), {closure#3}()

### Community 115 - "FantasyController.php"
Cohesion: 0.14
Nodes (28): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+20 more)

### Community 117 - "Schemas"
Cohesion: 0.23
Nodes (6): Schemas, 6. Fáze 0 – Data Feasibility (výsledek), {closure#64}(), {closure#65}(), {closure#66}(), {closure#68}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (7): {closure#2}(), MessageRepository, MessageRules, {closure#7}(), {closure#15}(), {closure#45}(), {closure#59}()

### Community 121 - "2. Rozhodnutí (ADR)"
Cohesion: 0.17
Nodes (11): 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F1: Oddělená DB `dartiqo_fantasy`, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy (+3 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.14
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 128 - "UserRepository"
Cohesion: 0.06
Nodes (5): AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "SocialPayload"
Cohesion: 0.10
Nodes (4): SocialPayload, {closure#4}(), PollType, {closure#49}()

### Community 133 - "app"
Cohesion: 0.17
Nodes (9): TournamentAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), tournaments_db(), url() (+1 more)

### Community 134 - "groups.php"
Cohesion: 0.03
Nodes (14): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+6 more)

### Community 135 - "RotationEngine"
Cohesion: 0.08
Nodes (4): {closure#6}(), GameweekCatalog, ScoringEngine, RotationEngine

### Community 138 - "DARTIQO FANTASY – architektura"
Cohesion: 0.17
Nodes (11): 10. Provoz, 1. Analýza existujícího projektu, 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa, DARTIQO FANTASY – architektura (+3 more)

### Community 139 - "e"
Cohesion: 0.09
Nodes (22): e(), fa_form(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}() (+14 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.11
Nodes (6): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 144 - "career_db"
Cohesion: 0.15
Nodes (24): career_db(), advanceUntilType(), {closure#28}(), {closure#29}(), {closure#38}(), {closure#44}(), {closure#55}(), {closure#7}() (+16 more)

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

### Community 151 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 153 - "TournamentHub"
Cohesion: 0.14
Nodes (4): Geocoder, JobRunner, Audit, TournamentHub

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "watch.php"
Cohesion: 0.10
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 235 - "ImportContext"
Cohesion: 0.16
Nodes (3): {closure#32}(), Finder, ImportContext

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (26): CareerEngine, {closure#1}(), {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}() (+18 more)

### Community 240 - "Claims"
Cohesion: 0.21
Nodes (7): Claims, {closure#1}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}()

### Community 257 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 260 - "TournamentHub"
Cohesion: 0.12
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#47}()

### Community 261 - ".query"
Cohesion: 0.04
Nodes (23): JobRunner, {closure#6}(), JobScheduler, {closure#3}(), {closure#2}(), {closure#2}(), {closure#2}(), BlockService (+15 more)

### Community 262 - "SocialOpponents"
Cohesion: 0.05
Nodes (13): {closure#1}(), ClubService, ManagerLevel, CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}() (+5 more)

### Community 264 - "App\Controllers\Api\SafetyController"
Cohesion: 0.16
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 266 - ".generate"
Cohesion: 0.18
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 275 - "Dartiqo"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

### Community 276 - "12. Herní jádro, ekonomika a bodování (fáze 3–4)"
Cohesion: 0.29
Nodes (7): 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Herní kolo, Karty, Odměny, ceny, žebříčky, Rotace, Sestava a přestupy

## Knowledge Gaps
- **152 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `CareerQueries.php`, `OnlineMatchRepository`, `social/run.php`, `.query`, `TournamentEngine`, `groups.php`, `PdcDataImporter.php`, `SocialOpponents`, `safety/run.php`, `SocialMediaStorage`, `DARTIQO FANTASY – architektura`, `app`, `StatsCard`, `PdcDataImporter`, `FriendRepository`, `OnlineX01`, `DuelService`, `engagement.php`, `SocialPeople`, `.json`, `BattleService`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `App\Core\Database`, `SafetyShield`, `SocialNotifications`, `.get`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `ContentSnapshot`, `SafetyException`, `NewsArticleWriter`, `WatchService`, `FriendDossier`, `PlayerXp`, `SocialService`, `Closure`, `FriendDossier.php`, `App\Social\SocialPeople`, `SocialPush`, `App\Safety\SafetyShield`, `AvatarAdapter`, `CareerException`, `DeterministicRandom`, `TournamentEngine.php`, `CareerMigrator`, `4. Moduly (`app/Career`)`, `2. Rozhodnutí (ADR)`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `MessageInvites`?**
  _High betweenness centrality (0.235) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `UserRepository`, `social/run.php`, `TournamentHub`, `same`, `app`, `groups.php`, `Database`, `safety/run.php`, `DARTIQO FANTASY – architektura`, `App\Safety\SafetyShield`, `AvatarAdapter`, `CareerException`, `career-fetch-photos.php`, `Request`, `PushService`, `2. Rozhodnutí (ADR)`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.041) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.022532467532467532 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `.requireUser`, `.query`, `App\Controllers\Api\SafetyController`, `SocialMediaStorage`, `SocialController.php`, `GroupService`, `MessageService`, `DuelService`, `.edit`, `BattleService`, `SocialChallenges`, `SocialNotifications`, `.get`, `Database`, `WatchService`, `tournaments/run.php`, `SocialService`, `Closure`, `App\Social\SocialPeople`, `SocialPush`, `MessageRepository`?**
  _High betweenness centrality (0.033) - this node is a cross-community bridge._