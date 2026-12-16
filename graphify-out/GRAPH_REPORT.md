# Graph Report - dart-messaging  (2026-12-16)

## Corpus Check
- 426 files · ~384,930 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5217 nodes · 14136 edges · 236 communities (99 shown, 137 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 2828 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `19fb7ead`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- OnlineMatchRepository
- Request
- An
- .fetchAll
- .fetch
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
- PlayerProfileFactory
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
- .fetchAll
- CreateContext
- PdcDataImporter
- PageController
- n
- Zt
- PushService
- engine
- RankingEngine
- .scanVideo
- tn
- rs
- CareerWorldTest.php
- MatchInsights
- PlayerStats
- InvalidArgumentException
- SocialPayload
- SocialService.php
- Application
- .edit
- App\Repositories\OnlineMatchRepository
- groups.php
- CardContext
- s
- AbstractCard
- UserRepository
- App\Safety\SafetyShield
- PairStreaks
- .vote
- e
- battles.php
- NewsArticleWriter
- WatchService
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
- .register
- ModerationProvider
- LiveMatchPayload
- MatchPayload
- MessageCard
- MessageCards
- PresentContext
- BattleView
- GroupService
- watch.php
- Cs
- CareerMigrator
- WatchProvider
- career/dashboard.php
- ProfileService
- QuizType
- 1. Výchozí stav projektu (analýza)
- ranked-ui.php
- CareerDiagnostics
- Router
- MessageAdapter
- intro
- En
- MomentRepository
- TrustCenter.php
- SocialNotifications
- SocialPostType
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- helpers.php
- AchievementType
- ChallengeType
- StatsCard
- MessageInvites
- LeagueResultCard
- FindOpponentType
- ThisOrThatType
- career/_helpers.php
- app-nav.php
- PostType
- Career Difficulty Scaling Implementation Plan
- Obtížnost kariéry podle úrovně hráče
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- MatchType
- career.js
- keywords.php
- e2e-api.php
- MatchAudit
- applyHit
- app-friends.php
- announce-local.sh
- board.js
- {closure#1}
- {closure#1}
- {closure#17}
- LeagueSchedule

## God Nodes (most connected - your core abstractions)
1. `Database` - 281 edges
2. `Request` - 253 edges
3. `MessageRepository` - 110 edges
4. `MessageService` - 101 edges
5. `OnlineMatchRepository` - 98 edges
6. `uuid()` - 98 edges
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
- `ADR‑1: Oddělená databáze `dartiqo_carreer`` --references--> `career_db()`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Support/helpers.php
- `Fáze 1 – Foundation ✅ (tato větev)` --references--> `career_db()`  [INFERRED]
  CAREER_ROADMAP.md → app/Support/helpers.php

## Import Cycles
- None detected.

## Communities (236 total, 137 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (109): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+101 more)

### Community 1 - "social/run.php"
Cohesion: 0.03
Nodes (85): {closure#10}(), {closure#103}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}() (+77 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (10): An, bt, f(), Ie(), ke(), Mn(), Tn(), u() (+2 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (18): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+10 more)

### Community 6 - ".fetch"
Cohesion: 0.04
Nodes (23): {closure#9}(), {closure#1}(), TournamentEngine, TournamentStages, {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}() (+15 more)

### Community 7 - "CreateContext"
Cohesion: 0.09
Nodes (12): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, CreateContext, {closure#10}(), {closure#234}(), {closure#275}() (+4 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (53): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+45 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (29): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+21 more)

### Community 12 - "Js"
Cohesion: 0.05
Nodes (10): Ae(), d(), Di(), getValueForPixel(), js(), Js, qs(), xo (+2 more)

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
Nodes (14): SocialNotFound, {closure#28}(), SocialService, {closure#34}(), {closure#106}(), {closure#107}(), {closure#34}(), {closure#37}() (+6 more)

### Community 17 - "SocialRepository"
Cohesion: 0.05
Nodes (14): SocialRepository, {closure#12}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+6 more)

### Community 18 - "va"
Cohesion: 0.05
Nodes (15): _a(), Ci(), Eo, generateLabels(), Hs, ki(), la(), Oi() (+7 more)

### Community 19 - "FriendRepository"
Cohesion: 0.10
Nodes (4): PeopleController, FriendController, View, FriendRepository

### Community 20 - "MessageService"
Cohesion: 0.09
Nodes (4): MessageService, {closure#10}(), {closure#33}(), {closure#48}()

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (11): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 22 - "safety/run.php"
Cohesion: 0.04
Nodes (52): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+44 more)

### Community 23 - "DuelService"
Cohesion: 0.07
Nodes (5): DuelCard, DuelChallenges, DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (20): SocialPeople, StoryLayers, SocialPostTypes, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+12 more)

### Community 26 - "MatchRepository"
Cohesion: 0.07
Nodes (5): LiveMatchController, MatchController, GameController, LiveController, MatchRepository

### Community 28 - "no"
Cohesion: 0.10
Nodes (9): buildLookupTable(), eo(), Fo(), _generate(), _getTimestampsForTable(), initOffsets(), no, nt() (+1 more)

### Community 29 - "LeagueService"
Cohesion: 0.09
Nodes (3): LeagueRepository, LeagueService, LeagueTable

### Community 30 - "PlayerProfileFactory"
Cohesion: 0.09
Nodes (6): CareerCalibration, CareerChronicle, CareerRules, FinanceEngine, SeasonCloser, WorldGenerator

### Community 32 - "SocialChallenges"
Cohesion: 0.12
Nodes (6): ChallengeRecorder, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.06
Nodes (18): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+10 more)

### Community 36 - ".json"
Cohesion: 0.09
Nodes (8): ApiController, DeviceController, OnlineMatchController, RankedController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 37 - "career_db"
Cohesion: 0.10
Nodes (55): career_db(), advanceUntilType(), {closure#10}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+47 more)

### Community 38 - ".input"
Cohesion: 0.05
Nodes (48): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+40 more)

### Community 39 - "StoryService"
Cohesion: 0.06
Nodes (20): StoryCleaner, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+12 more)

### Community 40 - "SafetyShield"
Cohesion: 0.10
Nodes (7): {closure#1}(), SafetyMaintenance, SafetyShield, RateLimiter, {closure#1}(), {closure#26}(), {closure#27}()

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (8): {closure#2}(), MessageRepository, MessageRules, {closure#7}(), {closure#15}(), {closure#45}(), {closure#59}(), {closure#63}()

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.04
Nodes (41): {closure#29}(), {closure#30}(), {closure#5}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#17}() (+33 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "App\Core\Database"
Cohesion: 0.06
Nodes (3): OnlineResult, DartiqoLiveProvider, WatchProviders

### Community 47 - ".fetchAll"
Cohesion: 0.08
Nodes (10): CareerPhotos, CareerQueries, {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 48 - "CreateContext"
Cohesion: 0.09
Nodes (4): AbstractType, DuelType, PhotoType, TextType

### Community 49 - "PdcDataImporter"
Cohesion: 0.10
Nodes (6): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, PdcDatasetValidator, 5a. Data a simulační hodnoty

### Community 50 - "PageController"
Cohesion: 0.09
Nodes (6): AuthController, FriendController, PageController, ProfileController, Request, ProfileService

### Community 52 - "n"
Cohesion: 0.07
Nodes (26): a(), aa(), afterDatasetsUpdate(), ca(), configure(), Do(), g(), ha (+18 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.15
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.09
Nodes (35): {closure#1}(), {closure#11}(), {closure#12}(), {closure#19}(), {closure#21}(), {closure#22}(), {closure#23}(), {closure#24}() (+27 more)

### Community 56 - "RankingEngine"
Cohesion: 0.09
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scanVideo"
Cohesion: 0.13
Nodes (3): ExternalTools, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.18
Nodes (3): at(), tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (16): {closure#13}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+8 more)

### Community 63 - "InvalidArgumentException"
Cohesion: 0.05
Nodes (13): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}() (+5 more)

### Community 64 - "SocialPayload"
Cohesion: 0.10
Nodes (3): SocialPayload, PollType, {closure#50}()

### Community 65 - "SocialService.php"
Cohesion: 0.07
Nodes (3): {closure#4}(), {closure#5}(), {closure#9}()

### Community 67 - ".edit"
Cohesion: 0.10
Nodes (16): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+8 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.14
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 69 - "groups.php"
Cohesion: 0.06
Nodes (3): {closure#27}(), {closure#29}(), {closure#30}()

### Community 70 - "CardContext"
Cohesion: 0.08
Nodes (3): CardContext, DuelResultCard, DuelView

### Community 71 - "s"
Cohesion: 0.09
Nodes (12): bo, De(), H(), ii(), label(), mo(), ne(), nn() (+4 more)

### Community 72 - "AbstractCard"
Cohesion: 0.07
Nodes (4): AbstractCard, LeagueCard, MatchResultCard, SystemEventCard

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (13): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+5 more)

### Community 76 - ".vote"
Cohesion: 0.13
Nodes (13): {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}(), {closure#35}() (+5 more)

### Community 77 - "e"
Cohesion: 0.14
Nodes (15): e(), {closure#1}(), tsc_chart(), tsc_csrf(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager() (+7 more)

### Community 78 - "battles.php"
Cohesion: 0.08
Nodes (9): CheckoutSolver, {closure#10}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}() (+1 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 82 - "LeagueService.php"
Cohesion: 0.09
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#5}(), {closure#9}()

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "SafetyException"
Cohesion: 0.09
Nodes (6): AuditLog, ForbiddenException, RateLimitedException, RestrictedException, SafetyException, StrikeService

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.22
Nodes (5): {closure#2}(), {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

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
Cohesion: 0.05
Nodes (6): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository, {closure#1}(), {closure#3}()

### Community 102 - "ModerationProvider"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 105 - "MessageCard"
Cohesion: 0.21
Nodes (3): MessageCard, {closure#11}(), {closure#34}()

### Community 106 - "MessageCards"
Cohesion: 0.10
Nodes (4): MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 108 - "BattleView"
Cohesion: 0.15
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 110 - "watch.php"
Cohesion: 0.05
Nodes (9): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, {closure#13}(), {closure#14}(), {closure#6}(), {closure#7}() (+1 more)

### Community 112 - "CareerMigrator"
Cohesion: 0.23
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "WatchProvider"
Cohesion: 0.17
Nodes (3): UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 117 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.17
Nodes (10): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze (+2 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "helpers.php"
Cohesion: 0.27
Nodes (8): {closure#1}(), asset(), auth(), bot_photo(), db(), load_env_file(), record_challenge_match(), url()

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 144 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 234 - "{closure#17}"
Cohesion: 0.33
Nodes (6): {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}(), {closure#31}(), uuid()

## Knowledge Gaps
- **137 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `.fetch`, `CreateContext`, `StatsCard`, `MessageInvites`, `BlockService`, `TournamentEngine.php`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `safety/run.php`, `DuelService`, `engagement.php`, `RuntimeException`, `MatchRepository`, `BattleService`, `SocialPeople`, `PlayerProfileFactory`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `StoryService`, `SafetyShield`, `App\Core\Database`, `.fetchAll`, `PdcDataImporter`, `PushService`, `RankingEngine`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `CardContext`, `UserRepository`, `App\Safety\SafetyShield`, `PairStreaks`, `NewsArticleWriter`, `SafetyException`, `FriendDossier`, `PlayerXp`, `PlayerProfileFactory`, `FriendDossier.php`, `Closure`, `ModerationProvider`, `MessageCards`, `CareerMigrator`, `1. Výchozí stav projektu (analýza)`, `CareerDiagnostics`, `MessageAdapter`, `MomentRepository`, `TrustCenter.php`, `SocialNotifications`?**
  _High betweenness centrality (0.204) - this node is a cross-community bridge._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.023076923076923078 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `PageController` to `RankedLeagues`, `Application`, `Request`, `.json`, `.fetchAll`, `.register`, `.input`, `.all`, `SocialController.php`, `Throwable`, `FriendRepository`, `safety/run.php`, `Router`, `MatchRepository`, `SafetyAdminController`, `MomentRepository`?**
  _High betweenness centrality (0.059) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02631578947368421 - nodes in this community are weakly interconnected._
- **Why does `e()` connect `e` to `ui.php`, `Application`, `app-career.php`, `app-friends.php`, `helpers.php`, `public/dashboard.php`, `{closure#1}`, `career/_helpers.php`, `app-nav.php`, `{closure#1}`, `app-statistics.php`, `safety/settings.php`, `keywords.php`?**
  _High betweenness centrality (0.044) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.09502262443438914 - nodes in this community are weakly interconnected._
- **Should `Request` be split into smaller, more focused modules?**
  _Cohesion score 0.07887323943661972 - nodes in this community are weakly interconnected._