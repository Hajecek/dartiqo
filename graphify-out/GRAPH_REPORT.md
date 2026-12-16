# Graph Report - steel  (2026-12-17)

## Corpus Check
- 503 files · ~431,575 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5800 nodes · 15850 edges · 251 communities (109 shown, 142 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3095 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `7d9fc134`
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
- Request
- messages.php
- Request
- .social
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- SocialNotFound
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
- .time
- bn
- .present
- FriendDossier
- PlayerXp
- SafetyAdminController
- SocialService
- GroupService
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
- web.php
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
- .edit
- .sendToGroup
- PresentContext
- StoryLayers.php
- PostType
- InvalidArgumentException
- e
- BlockService
- career/_helpers.php
- app-nav.php
- Provider
- TournamentCard
- Obtížnost kariéry podle úrovně hráče
- .time
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentEngine.php
- .register
- career.js
- keywords.php
- e2e-api.php
- applyHit
- Router
- announce-local.sh
- board.js
- AchievementType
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
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Testy` --references--> `FakeModeration`  [INFERRED]
  docs/SAFETY_SHIELD.md → tests/safety/FakeModeration.php
- `1. Výchozí stav projektu (analýza)` --references--> `Database`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Core/Database.php

## Import Cycles
- None detected.

## Communities (251 total, 142 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (94): {closure#10}(), {closure#101}(), {closure#103}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}() (+86 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.12
Nodes (3): {closure#2}(), {closure#3}(), OnlineMatchRepository

### Community 3 - ".requireUser"
Cohesion: 0.06
Nodes (9): ApiController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, SocialGroupsController, SocialMessagesController, SocialWatchController (+1 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.06
Nodes (14): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+6 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.06
Nodes (6): CareerChronicle, CareerRules, FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (54): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#24}(), {closure#25}() (+46 more)

### Community 10 - ".social"
Cohesion: 0.17
Nodes (8): {closure#6}(), {closure#7}(), KeywordRepository, AuditLog, {closure#54}(), {closure#55}(), {closure#56}(), {closure#57}()

### Community 11 - "SocialMediaStorage"
Cohesion: 0.05
Nodes (24): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository (+16 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (50): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+42 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.09
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, WorldGenerator, DeterministicRandom, {closure#1}()

### Community 16 - "SocialNotFound"
Cohesion: 0.09
Nodes (10): SocialNotFound, StoryService, {closure#271}(), {closure#272}(), {closure#273}(), {closure#274}(), {closure#276}(), {closure#277}() (+2 more)

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (14): SocialOpponents, SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+6 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.08
Nodes (4): FriendController, FriendController, FriendRepository, FriendNotifier

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (9): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+1 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (24): SettingsEditor, check(), {closure#1}(), {closure#2}(), {closure#26}(), {closure#37}(), {closure#38}(), {closure#39}() (+16 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (20): MessageRules, SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+12 more)

### Community 26 - "MatchRepository"
Cohesion: 0.07
Nodes (6): GameController, LiveController, {closure#1}(), {closure#3}(), MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "career_db"
Cohesion: 0.17
Nodes (44): career_db(), {closure#10}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#28}(), {closure#29}() (+36 more)

### Community 30 - "groups.php"
Cohesion: 0.06
Nodes (9): CheckoutCard, {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}() (+1 more)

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
Nodes (23): CalendarEngine, {closure#1}(), CareerWorld, {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+15 more)

### Community 36 - ".json"
Cohesion: 0.11
Nodes (4): AuthController, MatchController, OnlineMatchController, RankedController

### Community 37 - "ProviderUnavailable"
Cohesion: 0.04
Nodes (13): Reports, Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, PosterVisionProvider, SerpAPIProvider (+5 more)

### Community 38 - ".input"
Cohesion: 0.07
Nodes (46): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#11}(), {closure#12}() (+38 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.08
Nodes (7): Distance, Deduplicator, {closure#1}(), ImportPipeline, VerificationEngine, Text, TournamentRepository

### Community 40 - "SafetyShield"
Cohesion: 0.10
Nodes (6): {closure#1}(), SafetyMaintenance, SafetyShield, RateLimiter, {closure#27}(), {closure#28}()

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (5): MessageRepository, {closure#7}(), SocialPush, {closure#63}(), {closure#72}()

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
Cohesion: 0.07
Nodes (11): {closure#1}(), CareerPhotos, CareerQueries, CareerStateReader, {closure#3}(), {closure#5}(), {closure#3}(), {closure#1}() (+3 more)

### Community 48 - "PresentContext"
Cohesion: 0.08
Nodes (6): AbstractType, CreateContext, DuelType, PhotoType, SocialPostType, {closure#234}()

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (10): DiscoveryResult, HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider, RSSImportProvider, SearchProvider, SourceProvider (+2 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (32): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+24 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 55 - "engine"
Cohesion: 0.07
Nodes (41): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#19}(), {closure#20}(), {closure#21}() (+33 more)

### Community 56 - ".fetchAll"
Cohesion: 0.11
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scanVideo"
Cohesion: 0.13
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.06
Nodes (20): {closure#10}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#24}() (+12 more)

### Community 62 - "PlayerStats"
Cohesion: 0.12
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 65 - "SocialService.php"
Cohesion: 0.07
Nodes (3): {closure#4}(), {closure#5}(), {closure#9}()

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.20
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - ".instance"
Cohesion: 0.07
Nodes (19): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}() (+11 more)

### Community 70 - "CardContext"
Cohesion: 0.08
Nodes (4): AbstractCard, CardContext, MatchResultCard, SystemEventCard

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#48}(), {closure#49}(), {closure#50}()

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (12): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+4 more)

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "SafetyException"
Cohesion: 0.11
Nodes (5): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 78 - "TournamentHub"
Cohesion: 0.11
Nodes (4): tournaments_db(), Geocoder, JobRunner, TournamentHub

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.10
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (40): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+32 more)

### Community 82 - ".time"
Cohesion: 0.05
Nodes (13): {closure#22}(), {closure#26}(), Claims, {closure#1}(), Comments, Notifier, Submissions, Facts (+5 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (39): {closure#12}(), {closure#28}(), SocialService, {closure#10}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}() (+31 more)

### Community 89 - "GroupService"
Cohesion: 0.16
Nodes (5): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), GroupService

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
Cohesion: 0.11
Nodes (5): MatchType, PollType, TextType, {closure#5}(), {closure#46}()

### Community 100 - "App\Social\Messages\MessageService"
Cohesion: 0.09
Nodes (10): {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}(), {closure#4}() (+2 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 105 - "groups.php"
Cohesion: 0.04
Nodes (5): {closure#20}(), {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 106 - "Database"
Cohesion: 0.06
Nodes (6): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository, OpenAiTranscriber, MessageInvites

### Community 107 - ".all"
Cohesion: 0.07
Nodes (29): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+21 more)

### Community 108 - "BattleView"
Cohesion: 0.15
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (6): {closure#2}(), CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

### Community 112 - "CareerMigrator"
Cohesion: 0.17
Nodes (6): CareerMigrator, advanceUntilType(), {closure#2}(), {closure#3}(), {closure#5}(), AssertionFailed

### Community 113 - "WatchProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.05
Nodes (6): {closure#1}(), CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider, SafeHttp, {closure#30}()

### Community 115 - "web.php"
Cohesion: 0.11
Nodes (6): DeviceController, LiveMatchController, PeopleController, TournamentPublicController, View, ProfileService

### Community 116 - "PdcDataImporter"
Cohesion: 0.09
Nodes (7): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 120 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 121 - ".fetch"
Cohesion: 0.04
Nodes (24): MessageAdapter, ReporterScoped, SafetySettings, {closure#1}(), {closure#3}(), SpamGuard, StrikeService, {closure#1}() (+16 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.11
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.10
Nodes (16): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+8 more)

### Community 139 - "e"
Cohesion: 0.10
Nodes (18): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_ago() (+10 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 144 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#45}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - ".time"
Cohesion: 0.10
Nodes (6): ImportContext, BudgetExceeded, {closure#1}(), RadarJobs, Regions, SourceCatalog

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 151 - "TournamentEngine.php"
Cohesion: 0.05
Nodes (10): {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), SeasonCloser, {closure#7}() (+2 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "CheckoutCoach"
Cohesion: 0.12
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 242 - "Dartiqo Career – roadmapa"
Cohesion: 0.14
Nodes (12): Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness, Rizika a závislosti zjištěné při analýze, Stav po fázích 2–4 (+4 more)

## Knowledge Gaps
- **142 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `InvalidArgumentException`, `.social`, `BlockService`, `SocialMediaStorage`, `DeterministicRandom`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `safety/run.php`, `TournamentEngine.php`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SeasonEngine`, `ProviderUnavailable`, `SafetyShield`, `CareerQueries`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `.instance`, `App\Safety\SafetyShield`, `SafetyException`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `Closure`, `FriendDossier.php`, `App\Social\SocialPeople`, `OpenAiModeration`, `groups.php`, `PlayerProfileFactory`, `CareerMigrator`, `PdcDataImporter`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.221) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `.requireUser`, `.fetchAll`, `Request`, `InvalidArgumentException`, `SocialController.php`, `FriendRepository`, `.register`, `MatchRepository`, `RankedLeagues`, `Router`, `.json`, `.input`, `.update`, `Application`, `.instance`, `SafetyException`, `SafetyAdminController`, `MatchPayload`, `Database`, `.all`, `web.php`, `MomentRepository`?**
  _High betweenness centrality (0.037) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.024539877300613498 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `Router`, `SeasonEngine`, `.input`, `Request`, `SafetyShield`, `Auth`, `Database`, `.all`, `TournamentHub`, `CareerMigrator`, `tournaments/run.php`, `safety/run.php`, `MomentRepository`?**
  _High betweenness centrality (0.026) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.12270531400966184 - nodes in this community are weakly interconnected._