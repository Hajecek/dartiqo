# Graph Report - dart-messaging  (2026-12-16)

## Corpus Check
- 405 files · ~364,362 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 4844 nodes · 13093 edges · 234 communities (93 shown, 141 thin omitted)
- Extraction: 81% EXTRACTED · 19% INFERRED · 0% AMBIGUOUS · INFERRED: 2539 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `d2c5b3f4`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- Database
- Request
- An
- .fetchAll
- .fetch
- SocialMediaStorage
- messages.php
- .all
- .query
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
- PdcDatasetValidator
- PlayerProfileFactory
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- .json
- same
- .input
- StoryService
- SafetyShield
- MessageRepository
- app.js
- .lobbyOpponent
- TextNormalizer
- jn
- .instance
- .social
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
- MessageService.php
- SocialPayload
- SocialService.php
- Application
- .edit
- career_db
- Eo
- CardContext
- DuelChallenges
- AbstractCard
- UserRepository
- ContentSnapshot
- PairStreaks
- .vote
- e
- battles.php
- NewsArticleWriter
- PostAdapter
- SocialPush
- SafetyController
- bn
- SafetyException
- FriendDossier
- PlayerXp
- Auth
- MomentRepository
- SocialOpponents
- b
- SafetyAdminController
- renderRegister
- package.json
- FriendDossier.php
- url
- checkout.js
- ui.php
- SafetyShield.php
- .register
- AvatarAdapter
- ModerationProvider
- LiveMatchPayload
- MatchPayload
- MessageCard
- MessageCards
- PresentContext
- BattleView
- .present
- CheckoutSolver
- Cs
- CareerMigrator
- OpenAiModeration
- ProfileService
- QuizType
- 1. Výchozí stav projektu (analýza)
- ranked-ui.php
- CareerDiagnostics
- Router
- MessageAdapter
- intro
- En
- MomentStorage
- Quarantine
- MomentPayload
- SocialNotifications
- SocialPostType
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- .show
- AchievementType
- ChallengeType
- BioAdapter
- ProfileNameAdapter
- BattleCard
- FindOpponentType
- ThisOrThatType
- career/_helpers.php
- app-nav.php
- ProfileAdapter
- Career Difficulty Scaling Implementation Plan
- Obtížnost kariéry podle úrovně hráče
- .update
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- MatchType
- DuelService.php
- career.js
- keywords.php
- e2e-api.php
- applyHit
- app-friends.php
- announce-local.sh
- board.js
- {closure#1}
- {closure#1}

## God Nodes (most connected - your core abstractions)
1. `Database` - 293 edges
2. `Request` - 285 edges
3. `OnlineMatchRepository` - 98 edges
4. `uuid()` - 98 edges
5. `SocialPeople` - 93 edges
6. `SafetyShield` - 89 edges
7. `MessageService` - 83 edges
8. `MessageRepository` - 79 edges
9. `SocialService` - 79 edges
10. `engine()` - 76 edges

## Surprising Connections (you probably didn't know these)
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `4. Moduly (`app/Career`)` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `4. Moduly (`app/Career`)` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php

## Import Cycles
- None detected.

## Communities (234 total, 141 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (98): {closure#10}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}() (+90 more)

### Community 2 - "Database"
Cohesion: 0.07
Nodes (17): Database, {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+9 more)

### Community 3 - "Request"
Cohesion: 0.08
Nodes (3): SocialController, SocialMessagesController, Request

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (20): CareerEngine, {closure#1}(), {closure#10}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), CareerPhotos (+12 more)

### Community 6 - ".fetch"
Cohesion: 0.07
Nodes (6): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages, {closure#1}(), {closure#3}()

### Community 7 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (13): MessageAttachments, SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, StoryRepository, {closure#10}(), {closure#17}() (+5 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (50): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+42 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (29): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+21 more)

### Community 10 - ".query"
Cohesion: 0.05
Nodes (19): ApiTokenRepository, AuditLog, BlockService, {closure#3}(), StrikeService, {closure#1}(), {closure#2}(), {closure#3}() (+11 more)

### Community 11 - "TournamentEngine.php"
Cohesion: 0.03
Nodes (12): {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#1}(), {closure#3}() (+4 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (53): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+45 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.08
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`), {closure#1}()

### Community 16 - "SocialService"
Cohesion: 0.10
Nodes (5): SocialNotFound, {closure#28}(), SocialService, {closure#34}(), {closure#54}()

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (15): SocialRepository, {closure#12}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#234}(), {closure#42}() (+7 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.08
Nodes (5): FriendController, PeopleController, FriendController, View, FriendRepository

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (10): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness (+2 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (33): check(), {closure#11}(), {closure#12}(), {closure#14}(), {closure#16}(), {closure#2}(), {closure#25}(), {closure#3}() (+25 more)

### Community 23 - "DuelService"
Cohesion: 0.09
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.04
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (19): MessageRules, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 26 - "MatchRepository"
Cohesion: 0.07
Nodes (6): AuthController, LiveMatchController, MatchController, GameController, LiveController, MatchRepository

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "PdcDatasetValidator"
Cohesion: 0.10
Nodes (7): {closure#3}(), {closure#4}(), PdcDatasetValidator, CareerInput, {closure#9}(), 6. Bezpečnost, ADR‑5: Ukládání, souběh a idempotence

### Community 30 - "PlayerProfileFactory"
Cohesion: 0.08
Nodes (11): {closure#2}(), CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, CareerWorld, PlayerProfileFactory, SeasonCloser (+3 more)

### Community 31 - "TrustCenter"
Cohesion: 0.08
Nodes (3): {closure#4}(), TrustCenter, {closure#35}()

### Community 32 - "SocialChallenges"
Cohesion: 0.07
Nodes (15): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, asset(), auth(), bot_photo() (+7 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.09
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.09
Nodes (12): CalendarEngine, {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, 2. Rozhodnutí (ADR), ADR‑2: Integrita mezi databázemi v aplikační vrstvě (+4 more)

### Community 36 - ".json"
Cohesion: 0.12
Nodes (5): ApiController, DeviceController, MomentController, OnlineMatchController, RankedController

### Community 37 - "same"
Cohesion: 0.12
Nodes (41): {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#21}() (+33 more)

### Community 38 - ".input"
Cohesion: 0.11
Nodes (31): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+23 more)

### Community 39 - "StoryService"
Cohesion: 0.08
Nodes (19): SocialQuotaExceeded, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}(), {closure#260}() (+11 more)

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (7): {closure#4}(), AccountActions, SafetyMaintenance, {closure#1}(), SafetyShield, RateLimiter, {closure#1}()

### Community 41 - "MessageRepository"
Cohesion: 0.07
Nodes (4): MessageRepository, {closure#15}(), {closure#63}(), {closure#72}()

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.06
Nodes (28): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+20 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.09
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - ".instance"
Cohesion: 0.09
Nodes (18): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#5}(), {closure#8}(), {closure#9}(), SettingsEditor (+10 more)

### Community 47 - ".social"
Cohesion: 0.15
Nodes (9): {closure#6}(), {closure#7}(), KeywordRepository, {closure#1}(), {closure#26}(), {closure#27}(), {closure#36}(), {closure#37}() (+1 more)

### Community 48 - "CreateContext"
Cohesion: 0.07
Nodes (6): AbstractType, CreateContext, DuelType, PhotoType, PostType, TextType

### Community 49 - "PdcDataImporter"
Cohesion: 0.08
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 52 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.10
Nodes (26): {closure#12}(), {closure#13}(), {closure#14}(), {closure#20}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+18 more)

### Community 56 - "RankingEngine"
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
Cohesion: 0.07
Nodes (11): {closure#14}(), {closure#15}(), {closure#16}(), {closure#18}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}() (+3 more)

### Community 62 - "PlayerStats"
Cohesion: 0.11
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "MessageService.php"
Cohesion: 0.10
Nodes (9): {closure#1}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+1 more)

### Community 67 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 68 - "career_db"
Cohesion: 0.14
Nodes (26): career_db(), advanceUntilType(), {closure#1}(), {closure#28}(), {closure#29}(), {closure#38}(), {closure#44}(), {closure#55}() (+18 more)

### Community 69 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 72 - "AbstractCard"
Cohesion: 0.09
Nodes (3): AbstractCard, CheckoutCard, SystemEventCard

### Community 76 - ".vote"
Cohesion: 0.09
Nodes (17): SocialPostTypes, {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}() (+9 more)

### Community 77 - "e"
Cohesion: 0.14
Nodes (15): e(), {closure#1}(), tsc_chart(), tsc_csrf(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager() (+7 more)

### Community 78 - "battles.php"
Cohesion: 0.09
Nodes (8): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "PostAdapter"
Cohesion: 0.11
Nodes (3): PostAdapter, StoryAdapter, Co se kontroluje

### Community 82 - "SafetyController"
Cohesion: 0.16
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "SafetyException"
Cohesion: 0.12
Nodes (5): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 88 - "MomentRepository"
Cohesion: 0.12
Nodes (3): MomentRepository, {closure#31}(), MomentType

### Community 89 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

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

### Community 102 - "ModerationProvider"
Cohesion: 0.15
Nodes (4): ModerationProvider, ProviderUnavailable, Testy, FakeModeration

### Community 112 - "CareerMigrator"
Cohesion: 0.21
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "OpenAiModeration"
Cohesion: 0.19
Nodes (3): OpenAiModeration, ProviderRejected, {closure#13}()

### Community 117 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.18
Nodes (9): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze, Kariéra (Dartiqo Career) (+1 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - ".show"
Cohesion: 0.22
Nodes (8): {closure#29}(), {closure#30}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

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

## Knowledge Gaps
- **141 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `social/run.php`, `.fetchAll`, `.fetch`, `SocialMediaStorage`, `BioAdapter`, `ProfileNameAdapter`, `.query`, `TournamentEngine.php`, `ProfileAdapter`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `DuelService`, `engagement.php`, `DuelService.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `PlayerProfileFactory`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `BattleRepository.php`, `.input`, `SafetyShield`, `MessageRepository`, `.social`, `PdcDataImporter`, `PushService`, `RankingEngine`, `PlayerStats`, `Application`, `career_db`, `UserRepository`, `ContentSnapshot`, `PairStreaks`, `NewsArticleWriter`, `PostAdapter`, `SocialPush`, `SafetyException`, `FriendDossier`, `PlayerXp`, `MomentRepository`, `SocialOpponents`, `FriendDossier.php`, `InvalidArgumentException`, `SafetyShield.php`, `AvatarAdapter`, `MessageCards`, `CareerMigrator`, `OpenAiModeration`, `1. Výchozí stav projektu (analýza)`, `CareerDiagnostics`, `MessageAdapter`, `SocialNotifications`?**
  _High betweenness centrality (0.232) - this node is a cross-community bridge._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `Database`, `.fetchAll`, `.all`, `SocialController.php`, `.update`, `FriendRepository`, `MatchRepository`, `.json`, `.input`, `.instance`, `PdcDataImporter`, `PageController`, `Application`, `UserRepository`, `SafetyController`, `SafetyAdminController`, `.register`, `ProfileService`, `Router`?**
  _High betweenness centrality (0.090) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.023879950941490515 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `Database`, `SocialMediaStorage`, `messages.php`, `.query`, `SocialController.php`, `SocialService`, `SocialRepository`, `MessageService`, `safety/run.php`, `DuelService`, `engagement.php`, `DuelService.php`, `BattleService`, `SocialChallenges`, `.input`, `StoryService`, `MessageRepository`, `.instance`, `CreateContext`, `PlayerStats`, `MessageService.php`, `.edit`, `CardContext`, `UserRepository`, `PairStreaks`, `battles.php`, `SocialPush`, `SafetyController`, `MessageCards`, `SocialNotifications`?**
  _High betweenness centrality (0.058) - this node is a cross-community bridge._
- **Should `Database` be split into smaller, more focused modules?**
  _Cohesion score 0.06872393661384488 - nodes in this community are weakly interconnected._
- **Should `Request` be split into smaller, more focused modules?**
  _Cohesion score 0.07883420926899187 - nodes in this community are weakly interconnected._