# Graph Report - dart-messaging  (2026-12-16)

## Corpus Check
- 427 files · ~386,001 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5233 nodes · 14189 edges · 228 communities (101 shown, 127 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 2840 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `200bd506`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- OnlineMatchRepository
- Request
- An
- .fetchAll
- TournamentEngine
- CreateContext
- messages.php
- .all
- BlockService
- TournamentEngine.php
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
- LeagueService
- watch.php
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- .json
- career_db
- .input
- StoryService
- SafetyShield
- MessageRepository
- app.js
- .lobbyOpponent
- TextNormalizer
- jn
- App\Core\Database
- CareerQueries
- CreateContext
- PdcDatasetValidator
- PageController
- n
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
- GroupService
- SocialPayload
- SocialService.php
- Application
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
- groups.php
- CardContext
- SocialNotifications
- AbstractCard
- UserRepository
- App\Safety\SafetyShield
- MomentStorage
- InvalidArgumentException
- e
- battles.php
- NewsArticleWriter
- App\Social\SocialPeople
- SocialPush
- LeagueService.php
- bn
- SafetyException
- FriendDossier
- PlayerXp
- Auth
- MomentType
- PlayerProfileFactory
- b
- SafetyAdminController
- renderRegister
- package.json
- url
- checkout.js
- ui.php
- Database
- MessageAttachments
- App\Social\Messages\MessageService
- Closure
- OpenAiModeration
- LiveMatchPayload
- MatchPayload
- MessageCard
- FriendNotifier
- PresentContext
- BattleView
- Eo
- Cs
- CareerMigrator
- WatchProvider
- .show
- PdcDataImporter
- QuizType
- 1. Výchozí stav projektu (analýza)
- ranked-ui.php
- CareerDiagnostics
- Career Difficulty Scaling Implementation Plan
- .fetch
- intro
- En
- MomentRepository
- TrustCenter.php
- MatchType
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- AchievementType
- ChallengeType
- FindOpponentType
- ThisOrThatType
- career/_helpers.php
- app-nav.php
- Obtížnost kariéry podle úrovně hráče
- PdcDataImporter.php
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- career.js
- keywords.php
- e2e-api.php
- applyHit
- announce-local.sh
- board.js
- {closure#1}
- {closure#1}
- CheckoutCoach
- LeagueSchedule
- CheckoutSolver
- MomentPayload

## God Nodes (most connected - your core abstractions)
1. `Database` - 281 edges
2. `Request` - 253 edges
3. `MessageRepository` - 102 edges
4. `OnlineMatchRepository` - 98 edges
5. `uuid()` - 98 edges
6. `MessageService` - 95 edges
7. `SafetyShield` - 85 edges
8. `SocialPeople` - 84 edges
9. `SocialService` - 79 edges
10. `engine()` - 76 edges

## Surprising Connections (you probably didn't know these)
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `Testy` --references--> `FakeModeration`  [INFERRED]
  docs/SAFETY_SHIELD.md → tests/safety/FakeModeration.php
- `4. Moduly (`app/Career`)` --references--> `SeasonCloser`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonCloser.php
- `4. Moduly (`app/Career`)` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php

## Import Cycles
- None detected.

## Communities (228 total, 127 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (108): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+100 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.09
Nodes (3): {closure#2}(), {closure#3}(), OnlineMatchRepository

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.06
Nodes (22): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+14 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (5): CareerRules, FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - "CreateContext"
Cohesion: 0.04
Nodes (23): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, {closure#10}(), {closure#11}() (+15 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (52): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+44 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (28): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+20 more)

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
Cohesion: 0.08
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "SocialService"
Cohesion: 0.07
Nodes (10): SocialNotFound, {closure#28}(), SocialService, {closure#34}(), {closure#186}(), {closure#187}(), {closure#34}(), {closure#5}() (+2 more)

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (14): SocialRepository, {closure#12}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+6 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.10
Nodes (3): FriendController, View, FriendRepository

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (6): {closure#6}(), MessageService, {closure#10}(), {closure#38}(), {closure#48}(), {closure#73}()

### Community 21 - "MatchEngine"
Cohesion: 0.07
Nodes (11): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 22 - "safety/run.php"
Cohesion: 0.04
Nodes (55): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+47 more)

### Community 23 - "DuelService"
Cohesion: 0.06
Nodes (6): DuelCard, DuelChallenges, DuelRepository, {closure#3}(), DuelService, DuelType

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (20): MessageRules, SocialPeople, SocialText, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+12 more)

### Community 26 - "MatchRepository"
Cohesion: 0.08
Nodes (6): LiveMatchController, MatchController, GameController, LiveController, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "LeagueService"
Cohesion: 0.08
Nodes (5): LeagueRepository, {closure#5}(), {closure#9}(), LeagueService, LeagueTable

### Community 30 - "watch.php"
Cohesion: 0.10
Nodes (4): {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 32 - "SocialChallenges"
Cohesion: 0.11
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.06
Nodes (16): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+8 more)

### Community 36 - ".json"
Cohesion: 0.16
Nodes (4): ApiController, DeviceController, OnlineMatchController, RankedController

### Community 37 - "career_db"
Cohesion: 0.11
Nodes (52): career_db(), advanceUntilType(), {closure#10}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+44 more)

### Community 38 - ".input"
Cohesion: 0.05
Nodes (48): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#2}(), {closure#3}() (+40 more)

### Community 39 - "StoryService"
Cohesion: 0.14
Nodes (9): StoryService, {closure#271}(), {closure#272}(), {closure#273}(), {closure#274}(), {closure#276}(), {closure#277}(), {closure#278}() (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (7): {closure#4}(), AccountActions, SafetyMaintenance, {closure#1}(), SafetyShield, RateLimiter, {closure#1}()

### Community 41 - "MessageRepository"
Cohesion: 0.09
Nodes (5): MessageRepository, {closure#15}(), {closure#59}(), {closure#63}(), {closure#72}()

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.04
Nodes (43): {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}() (+35 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.09
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - "CareerQueries"
Cohesion: 0.08
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+1 more)

### Community 48 - "CreateContext"
Cohesion: 0.08
Nodes (6): AbstractType, CreateContext, PhotoType, PostType, SocialPostType, {closure#234}()

### Community 50 - "PageController"
Cohesion: 0.08
Nodes (7): FriendController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, PageController, Request

### Community 52 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.15
Nodes (3): {closure#37}(), FcmTokenRepository, PushService

### Community 55 - "engine"
Cohesion: 0.09
Nodes (35): {closure#1}(), {closure#11}(), {closure#12}(), {closure#19}(), {closure#21}(), {closure#22}(), {closure#23}(), {closure#24}() (+27 more)

### Community 56 - ".fetchAll"
Cohesion: 0.07
Nodes (9): {closure#1}(), {closure#4}(), CareerStateReader, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, SeasonCloser (+1 more)

### Community 57 - ".scanVideo"
Cohesion: 0.12
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (17): {closure#13}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#23}(), {closure#24}() (+9 more)

### Community 63 - "GroupService"
Cohesion: 0.20
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 64 - "SocialPayload"
Cohesion: 0.12
Nodes (3): SocialPayload, {closure#4}(), {closure#50}()

### Community 66 - "Application"
Cohesion: 0.08
Nodes (3): Application, Router, ADR‑1: Oddělená databáze `dartiqo_carreer`

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.22
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - "groups.php"
Cohesion: 0.05
Nodes (3): {closure#32}(), {closure#34}(), {closure#35}()

### Community 70 - "CardContext"
Cohesion: 0.11
Nodes (3): CardContext, DuelResultCard, DuelView

### Community 72 - "AbstractCard"
Cohesion: 0.05
Nodes (7): AbstractCard, LeagueCard, LeagueResultCard, MatchResultCard, StatsCard, SystemEventCard, PlayerStats

### Community 73 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (14): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter (+6 more)

### Community 76 - "InvalidArgumentException"
Cohesion: 0.11
Nodes (3): PollType, SocialPostTypes, TextType

### Community 77 - "e"
Cohesion: 0.12
Nodes (17): e(), {closure#1}(), {closure#2}(), {closure#1}(), tsc_chart(), tsc_csrf(), tsc_detail(), tsc_here() (+9 more)

### Community 78 - "battles.php"
Cohesion: 0.09
Nodes (8): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "App\Social\SocialPeople"
Cohesion: 0.05
Nodes (6): {closure#2}(), MessageCards, WatchMatchCard, {closure#1}(), WatchProviders, WatchService

### Community 82 - "LeagueService.php"
Cohesion: 0.10
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "SafetyException"
Cohesion: 0.08
Nodes (7): AuditLog, {closure#1}(), ForbiddenException, RateLimitedException, RestrictedException, SafetyException, StrikeService

### Community 87 - "Auth"
Cohesion: 0.12
Nodes (9): Auth, {closure#1}(), asset(), auth(), bot_photo(), db(), load_env_file(), record_challenge_match() (+1 more)

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.11
Nodes (8): CareerCalibration, {closure#1}(), CareerChronicle, CareerWorld, PlayerProfileFactory, WorldGenerator, WorldSeeder, {closure#5}()

### Community 90 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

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

### Community 98 - "Database"
Cohesion: 0.06
Nodes (4): DartiqoStatsReader, Database, ApiTokenRepository, MessageInvites

### Community 100 - "App\Social\Messages\MessageService"
Cohesion: 0.06
Nodes (16): {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#2}(), {closure#4}(), {closure#6}(), {closure#1}() (+8 more)

### Community 102 - "OpenAiModeration"
Cohesion: 0.08
Nodes (8): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 105 - "MessageCard"
Cohesion: 0.11
Nodes (4): CheckoutCard, MessageCard, {closure#11}(), {closure#39}()

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 112 - "CareerMigrator"
Cohesion: 0.13
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), AssertionFailed

### Community 113 - "WatchProvider"
Cohesion: 0.13
Nodes (3): UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 114 - ".show"
Cohesion: 0.22
Nodes (8): {closure#29}(), {closure#30}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 115 - "PdcDataImporter"
Cohesion: 0.13
Nodes (6): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 117 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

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
Cohesion: 0.05
Nodes (23): {closure#2}(), {closure#1}(), {closure#1}(), {closure#3}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}() (+15 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.20
Nodes (3): MomentController, MomentRepository, FileResponse

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "CheckoutCoach"
Cohesion: 0.16
Nodes (4): {closure#4}(), {closure#1}(), CheckoutCoach, {closure#14}()

## Knowledge Gaps
- **127 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `CreateContext`, `BlockService`, `TournamentEngine.php`, `SocialRepository`, `PdcDataImporter.php`, `FriendRepository`, `MatchEngine`, `safety/run.php`, `DuelService`, `engagement.php`, `RuntimeException`, `MatchRepository`, `BattleService`, `SocialPeople`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `SafetyShield`, `App\Core\Database`, `CareerQueries`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `SocialNotifications`, `AbstractCard`, `UserRepository`, `App\Safety\SafetyShield`, `NewsArticleWriter`, `App\Social\SocialPeople`, `SafetyException`, `FriendDossier`, `PlayerXp`, `PlayerProfileFactory`, `FriendDossier.php`, `Closure`, `OpenAiModeration`, `FriendNotifier`, `CareerMigrator`, `PdcDataImporter`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.187) - this node is a cross-community bridge._
- **Are the 5 inferred relationships involving `MessageRepository` (e.g. with `{closure#12}()` and `{closure#9}()`) actually correct?**
  _`MessageRepository` has 5 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `PageController` to `RankedLeagues`, `Application`, `Request`, `.json`, `.fetchAll`, `.input`, `.all`, `UserRepository`, `InvalidArgumentException`, `SocialController.php`, `PdcDataImporter.php`, `FriendRepository`, `safety/run.php`, `MatchRepository`, `SafetyAdminController`, `MomentRepository`?**
  _High betweenness centrality (0.048) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.022220827317808046 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `CreateContext`, `messages.php`, `BlockService`, `SocialController.php`, `SocialService`, `SocialRepository`, `safety/run.php`, `DuelService`, `engagement.php`, `BattleService`, `SocialChallenges`, `.input`, `StoryService`, `MessageRepository`, `.lobbyOpponent`, `CreateContext`, `PageController`, `SocialNotifications`, `battles.php`, `App\Social\SocialPeople`, `SocialPush`, `Auth`, `Database`, `Closure`?**
  _High betweenness centrality (0.040) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.08983050847457627 - nodes in this community are weakly interconnected._