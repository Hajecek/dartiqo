# Graph Report - dart-messaging  (2026-12-16)

## Corpus Check
- 427 files · ~386,175 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5235 nodes · 14196 edges · 229 communities (101 shown, 128 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 2841 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `60e8e759`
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
- .instance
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
- .all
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
- SafetyController
- .social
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
- LeagueCard
- UserRepository
- AvatarAdapter
- MomentStorage
- InvalidArgumentException
- e
- battles.php
- NewsArticleWriter
- WatchService
- SocialPush
- LeagueService.php
- n
- SafetyException
- FriendDossier
- PlayerXp
- Auth
- .edit
- PlayerProfileFactory
- SocialOpponents
- PairStreaks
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
- StoryAdapter
- Router
- BattleView
- ContentSnapshot
- MessageAdapter
- Cs
- CareerMigrator
- WatchProvider
- PostAdapter
- PdcDataImporter
- sn
- 1. Výchozí stav projektu (analýza)
- ranked-ui.php
- CareerDiagnostics
- Career Difficulty Scaling Implementation Plan
- .query
- intro
- En
- MomentRepository
- TrustCenter.php
- .summary
- BioAdapter
- ProfileAdapter
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- CommentAdapter
- ContentAdapter
- ProfileNameAdapter
- career/_helpers.php
- app-nav.php
- Obtížnost kariéry podle úrovně hráče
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
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Testy` --references--> `FakeModeration`  [INFERRED]
  docs/SAFETY_SHIELD.md → tests/safety/FakeModeration.php
- `4. Moduly (`app/Career`)` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php

## Import Cycles
- None detected.

## Communities (229 total, 128 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.03
Nodes (98): addElements(), ai(), an(), ao(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw(), beforeLayout() (+90 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (104): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+96 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.10
Nodes (4): {closure#2}(), {closure#3}(), OnlineMatchRepository, {closure#2}()

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (21): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+13 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.09
Nodes (3): {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - "CreateContext"
Cohesion: 0.04
Nodes (33): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, StoryRepository, StoryService, {closure#11}(), {closure#12}() (+25 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (46): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+38 more)

### Community 9 - ".all"
Cohesion: 0.08
Nodes (5): CareerController, CareerController, PageController, Request, app()

### Community 10 - ".instance"
Cohesion: 0.09
Nodes (18): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}() (+10 more)

### Community 11 - "TournamentEngine.php"
Cohesion: 0.07
Nodes (4): {closure#4}(), {closure#7}(), {closure#8}(), GameDate

### Community 12 - "Js"
Cohesion: 0.06
Nodes (8): Ae(), d(), Di(), js(), Js, qs(), Xs(), Y()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.06
Nodes (11): As(), Bn(), _calculateBarValuePixels(), initialize(), Ls(), Ns, g(), Rs() (+3 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "SocialService"
Cohesion: 0.07
Nodes (17): SocialNotFound, {closure#28}(), SocialService, {closure#10}(), {closure#34}(), {closure#162}(), {closure#186}(), {closure#187}() (+9 more)

### Community 17 - "SocialRepository"
Cohesion: 0.05
Nodes (13): SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}(), {closure#51}() (+5 more)

### Community 18 - "va"
Cohesion: 0.06
Nodes (15): _a(), Ci(), Eo, f(), generateLabels(), getCenterPoint(), Hs, ki() (+7 more)

### Community 19 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, View, FriendRepository

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (11): {closure#6}(), MessageService, {closure#10}(), {closure#38}(), {closure#48}(), {closure#59}(), {closure#62}(), {closure#64}() (+3 more)

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (11): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (26): check(), {closure#2}(), {closure#25}(), {closure#36}(), {closure#37}(), {closure#38}(), {closure#39}(), {closure#40}() (+18 more)

### Community 23 - "DuelService"
Cohesion: 0.05
Nodes (7): DuelCard, DuelChallenges, DuelRepository, {closure#3}(), DuelService, DuelView, DuelType

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 26 - "MatchRepository"
Cohesion: 0.06
Nodes (12): ApiController, DeviceController, LiveMatchController, MatchController, {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController (+4 more)

### Community 28 - "no"
Cohesion: 0.03
Nodes (32): a(), aa(), afterDatasetsUpdate(), bo, buildLookupTable(), buildTicks(), ca(), configure() (+24 more)

### Community 30 - "watch.php"
Cohesion: 0.08
Nodes (4): {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 31 - "TrustCenter"
Cohesion: 0.10
Nodes (3): SafetyAdminController, TrustCenter, {closure#35}()

### Community 32 - "SocialChallenges"
Cohesion: 0.06
Nodes (15): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, asset(), auth(), bot_photo() (+7 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.09
Nodes (4): DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.09
Nodes (14): CalendarEngine, {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, 2. Rozhodnutí (ADR), ADR‑2: Integrita mezi databázemi v aplikační vrstvě (+6 more)

### Community 37 - "career_db"
Cohesion: 0.17
Nodes (44): career_db(), {closure#10}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#28}(), {closure#29}() (+36 more)

### Community 38 - ".input"
Cohesion: 0.06
Nodes (43): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#2}(), {closure#5}() (+35 more)

### Community 39 - ".all"
Cohesion: 0.17
Nodes (26): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+18 more)

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (8): ImageInspector, Ocr, ModerationProvider, OpenAiTranscriber, {closure#1}(), SafetyShield, RateLimiter, {closure#1}()

### Community 41 - "MessageRepository"
Cohesion: 0.07
Nodes (6): MessageRepository, MessageRules, {closure#15}(), {closure#45}(), {closure#63}(), {closure#72}()

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.05
Nodes (35): {closure#29}(), {closure#30}(), {closure#5}(), {closure#17}(), {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}() (+27 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.09
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "App\Core\Database"
Cohesion: 0.07
Nodes (3): OnlineResult, DartiqoLiveProvider, WatchProviders

### Community 47 - "CareerQueries"
Cohesion: 0.09
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+1 more)

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (17): {closure#31}(), AbstractType, ChallengeType, CreateContext, FindOpponentType, MatchType, MomentType, PhotoType (+9 more)

### Community 50 - "SafetyController"
Cohesion: 0.16
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 52 - ".social"
Cohesion: 0.18
Nodes (7): {closure#6}(), {closure#7}(), KeywordRepository, ReportService, {closure#26}(), {closure#27}(), {closure#28}()

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.07
Nodes (41): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#19}(), {closure#20}(), {closure#21}() (+33 more)

### Community 56 - ".fetchAll"
Cohesion: 0.08
Nodes (6): {closure#1}(), {closure#3}(), {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scanVideo"
Cohesion: 0.15
Nodes (3): ExternalTools, VideoInspector, SafetyMaintenance

### Community 58 - "tn"
Cohesion: 0.12
Nodes (4): at(), Qs, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (14): be(), ct(), ge(), gs(), ls, ms(), pe(), ps() (+6 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.06
Nodes (20): {closure#10}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#24}() (+12 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "GroupService"
Cohesion: 0.12
Nodes (4): {closure#1}(), {closure#5}(), {closure#6}(), GroupService

### Community 64 - "SocialPayload"
Cohesion: 0.08
Nodes (5): SocialPayload, {closure#4}(), PollType, {closure#49}(), {closure#50}()

### Community 65 - "SocialService.php"
Cohesion: 0.06
Nodes (4): {closure#12}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.17
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - "groups.php"
Cohesion: 0.05
Nodes (4): LeagueSchedule, {closure#32}(), {closure#34}(), {closure#35}()

### Community 70 - "CardContext"
Cohesion: 0.07
Nodes (5): AbstractCard, CardContext, DuelResultCard, MatchResultCard, SystemEventCard

### Community 73 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 76 - "InvalidArgumentException"
Cohesion: 0.13
Nodes (4): {closure#1}(), {closure#1}(), ModerationState, SocialQuotaExceeded

### Community 77 - "e"
Cohesion: 0.12
Nodes (17): e(), {closure#1}(), {closure#2}(), {closure#1}(), tsc_chart(), tsc_csrf(), tsc_detail(), tsc_here() (+9 more)

### Community 78 - "battles.php"
Cohesion: 0.09
Nodes (8): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 82 - "LeagueService.php"
Cohesion: 0.08
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#5}(), {closure#9}()

### Community 83 - "n"
Cohesion: 0.06
Nodes (29): b(), bn, ce(), de, Do(), e(), ei(), g() (+21 more)

### Community 84 - "SafetyException"
Cohesion: 0.12
Nodes (5): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 88 - ".edit"
Cohesion: 0.10
Nodes (16): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+8 more)

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.06
Nodes (17): {closure#2}(), CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, CareerWorld, FinanceEngine, PlayerProfileFactory (+9 more)

### Community 90 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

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
Cohesion: 0.07
Nodes (5): Database, ApiTokenRepository, {closure#1}(), {closure#3}(), AuditLog

### Community 99 - "MessageAttachments"
Cohesion: 0.08
Nodes (3): MessageAttachments, MessageInvites, AchievementType

### Community 100 - "App\Social\Messages\MessageService"
Cohesion: 0.06
Nodes (15): {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#2}(), {closure#4}(), {closure#1}(), {closure#17}() (+7 more)

### Community 101 - "Closure"
Cohesion: 0.06
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.09
Nodes (6): OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 105 - "MessageCard"
Cohesion: 0.16
Nodes (3): MessageCard, {closure#11}(), {closure#39}()

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 112 - "CareerMigrator"
Cohesion: 0.17
Nodes (6): CareerMigrator, advanceUntilType(), {closure#2}(), {closure#3}(), {closure#5}(), AssertionFailed

### Community 113 - "WatchProvider"
Cohesion: 0.17
Nodes (3): UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 115 - "PdcDataImporter"
Cohesion: 0.09
Nodes (7): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 116 - "sn"
Cohesion: 0.33
Nodes (3): nn(), on(), sn

### Community 117 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 120 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 121 - ".query"
Cohesion: 0.05
Nodes (16): BlockService, {closure#3}(), StrikeService, {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#10}() (+8 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.24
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
Cohesion: 0.08
Nodes (7): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

## Knowledge Gaps
- **128 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `ProfileAdapter`, `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `.time`, `CommentAdapter`, `ProfileNameAdapter`, `CreateContext`, `TournamentEngine.php`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `DuelService`, `engagement.php`, `SocialPeople`, `MatchRepository`, `BattleService`, `watch.php`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `SafetyShield`, `App\Core\Database`, `CareerQueries`, `.social`, `PushService`, `.fetchAll`, `PlayerStats`, `GroupService`, `Application`, `App\Repositories\OnlineMatchRepository`, `SocialNotifications`, `UserRepository`, `AvatarAdapter`, `InvalidArgumentException`, `NewsArticleWriter`, `SafetyException`, `FriendDossier`, `PlayerXp`, `PlayerProfileFactory`, `SocialOpponents`, `PairStreaks`, `FriendDossier.php`, `MessageAttachments`, `Closure`, `OpenAiModeration`, `StoryAdapter`, `ContentSnapshot`, `MessageAdapter`, `CareerMigrator`, `PostAdapter`, `PdcDataImporter`, `CareerDiagnostics`, `.query`, `MomentRepository`, `TrustCenter.php`, `BioAdapter`?**
  _High betweenness centrality (0.184) - this node is a cross-community bridge._
- **Are the 5 inferred relationships involving `MessageRepository` (e.g. with `{closure#12}()` and `{closure#9}()`) actually correct?**
  _`MessageRepository` has 5 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.02586206896551724 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `SocialChallenges`, `RankedLeagues`, `Application`, `Request`, `.json`, `.fetchAll`, `.input`, `.all`, `UserRepository`, `.instance`, `Router`, `SocialController.php`, `SafetyController`, `FriendRepository`, `MatchRepository`, `MomentRepository`, `TrustCenter`?**
  _High betweenness centrality (0.059) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.022988505747126436 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `OnlineMatchRepository`, `CreateContext`, `messages.php`, `.instance`, `SocialController.php`, `SocialService`, `SocialRepository`, `safety/run.php`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialChallenges`, `.input`, `MessageRepository`, `App\Core\Database`, `CreateContext`, `SafetyController`, `GroupService`, `SocialNotifications`, `InvalidArgumentException`, `battles.php`, `SocialPush`, `.edit`, `Database`, `Closure`, `.query`?**
  _High betweenness centrality (0.038) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.09966777408637874 - nodes in this community are weakly interconnected._