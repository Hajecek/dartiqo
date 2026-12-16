# Graph Report - dart-messaging  (2026-12-16)

## Corpus Check
- 421 files · ~377,167 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5067 nodes · 13747 edges · 227 communities (96 shown, 131 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 2742 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `03781f14`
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
- same
- groups.php
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- .json
- career_db
- .input
- PageController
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
- DuelCard
- SocialPayload
- SocialService.php
- Application
- App\Repositories\OnlineMatchRepository
- AbstractCard
- CardContext
- social_db
- Eo
- UserRepository
- AvatarAdapter
- b
- InvalidArgumentException
- e
- AbstractType
- NewsArticleWriter
- WatchService
- OnlineX01
- BlockService
- bn
- .present
- FriendDossier
- PlayerXp
- SocialGroupsController.php
- .edit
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
- App\Safety\SafetyShield
- OpenAiModeration
- LiveMatchPayload
- MatchPayload
- MessageCard
- FcmTokenRepository
- Router
- BattleView
- FriendNotifier
- ChallengeType
- Cs
- CareerMigrator
- WatchProvider
- ContentSnapshot
- PdcDataImporter
- PdcDataImporter.php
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
- MatchType
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- .time
- PollType
- app-friends.php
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

## God Nodes (most connected - your core abstractions)
1. `Database` - 281 edges
2. `Request` - 253 edges
3. `MessageService` - 102 edges
4. `uuid()` - 98 edges
5. `OnlineMatchRepository` - 97 edges
6. `MessageRepository` - 86 edges
7. `SafetyShield` - 85 edges
8. `SocialPeople` - 81 edges
9. `SocialService` - 79 edges
10. `engine()` - 76 edges

## Surprising Connections (you probably didn't know these)
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `ADR‑1: Oddělená databáze `dartiqo_carreer`` --references--> `career_db()`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Support/helpers.php
- `Fáze 1 – Foundation ✅ (tato větev)` --references--> `career_db()`  [INFERRED]
  CAREER_ROADMAP.md → app/Support/helpers.php

## Import Cycles
- None detected.

## Communities (227 total, 131 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (97): {closure#10}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}() (+89 more)

### Community 3 - "Request"
Cohesion: 0.09
Nodes (3): DeviceController, SocialController, Request

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.04
Nodes (30): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+22 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (4): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - "CreateContext"
Cohesion: 0.06
Nodes (20): SocialQuotaExceeded, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+12 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (50): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+42 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (30): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+22 more)

### Community 10 - ".instance"
Cohesion: 0.06
Nodes (21): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}() (+13 more)

### Community 11 - "CreateContext"
Cohesion: 0.07
Nodes (11): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, CreateContext, PostType (+3 more)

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
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "SocialService"
Cohesion: 0.08
Nodes (12): {closure#28}(), SocialService, {closure#29}(), {closure#30}(), {closure#34}(), {closure#5}(), {closure#17}(), {closure#41}() (+4 more)

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (14): SocialRepository, {closure#12}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}() (+6 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.08
Nodes (4): FriendController, PeopleController, FriendController, FriendRepository

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (6): MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#72}(), {closure#73}()

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (32): SettingsEditor, check(), {closure#11}(), {closure#12}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#2}() (+24 more)

### Community 23 - "DuelService"
Cohesion: 0.12
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (19): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 26 - "MatchRepository"
Cohesion: 0.06
Nodes (8): AuthController, LiveMatchController, MatchController, GameController, LiveController, View, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "same"
Cohesion: 0.10
Nodes (40): advanceUntilType(), {closure#1}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+32 more)

### Community 30 - "groups.php"
Cohesion: 0.03
Nodes (11): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#13}() (+3 more)

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (9): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, record_challenge_match(), {closure#188}(), {closure#189}() (+1 more)

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.05
Nodes (13): {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, {closure#7}() (+5 more)

### Community 37 - "career_db"
Cohesion: 0.15
Nodes (25): career_db(), {closure#10}(), {closure#28}(), {closure#29}(), {closure#37}(), {closure#38}(), {closure#44}(), {closure#55}() (+17 more)

### Community 38 - ".input"
Cohesion: 0.05
Nodes (39): ApiController, {closure#1}(), SocialGroupsController, {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+31 more)

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (6): ContentAdapter, AccountActions, OpenAiTranscriber, SafetyShield, RateLimiter, {closure#1}()

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (7): {closure#2}(), MessageRepository, MessageRules, {closure#7}(), SocialPush, {closure#15}(), {closure#45}()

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
Nodes (10): CareerPhotos, CareerQueries, {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 48 - "PresentContext"
Cohesion: 0.10
Nodes (3): PresentContext, SocialPostType, VotingType

### Community 50 - "SafetyController"
Cohesion: 0.21
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 52 - ".social"
Cohesion: 0.11
Nodes (13): {closure#6}(), {closure#7}(), KeywordRepository, SafetyMaintenance, {closure#26}(), {closure#27}(), {closure#53}(), {closure#54}() (+5 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 55 - "engine"
Cohesion: 0.12
Nodes (23): {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#32}() (+15 more)

### Community 56 - ".fetchAll"
Cohesion: 0.07
Nodes (13): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅ (+5 more)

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
Nodes (16): {closure#13}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#23}(), {closure#24}() (+8 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "DuelCard"
Cohesion: 0.09
Nodes (3): DuelCard, DuelChallenges, DuelType

### Community 64 - "SocialPayload"
Cohesion: 0.12
Nodes (3): SocialPayload, {closure#4}(), {closure#50}()

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.20
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - "AbstractCard"
Cohesion: 0.08
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 71 - "social_db"
Cohesion: 0.17
Nodes (8): SafetyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), social_db(), url()

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 73 - "UserRepository"
Cohesion: 0.07
Nodes (5): AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 74 - "AvatarAdapter"
Cohesion: 0.05
Nodes (7): AvatarAdapter, BioAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter, AvatarStorage, Co se kontroluje

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "InvalidArgumentException"
Cohesion: 0.11
Nodes (4): AuditLog, {closure#1}(), RestrictedException, StrikeService

### Community 77 - "e"
Cohesion: 0.14
Nodes (15): e(), {closure#1}(), tsc_chart(), tsc_csrf(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager() (+7 more)

### Community 78 - "AbstractType"
Cohesion: 0.12
Nodes (3): AbstractType, PhotoType, TextType

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "SocialGroupsController.php"
Cohesion: 0.27
Nodes (9): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+1 more)

### Community 88 - ".edit"
Cohesion: 0.04
Nodes (37): SocialText, SocialPostTypes, {closure#10}(), {closure#101}(), {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}() (+29 more)

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.05
Nodes (16): CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, CareerStateReader, CareerWorld, PlayerProfileFactory, SaveGameEngine (+8 more)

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
Cohesion: 0.07
Nodes (13): {closure#4}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+5 more)

### Community 101 - "App\Safety\SafetyShield"
Cohesion: 0.04
Nodes (8): {closure#1}(), {closure#1}(), {closure#2}(), MessageCards, {closure#1}(), {closure#5}(), {closure#1}(), {closure#14}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.08
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 105 - "MessageCard"
Cohesion: 0.21
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 112 - "CareerMigrator"
Cohesion: 0.23
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "WatchProvider"
Cohesion: 0.10
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 114 - "ContentSnapshot"
Cohesion: 0.07
Nodes (4): CommentAdapter, PostAdapter, ContentSnapshot, ModerationState

### Community 115 - "PdcDataImporter"
Cohesion: 0.13
Nodes (6): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.22
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 121 - ".fetch"
Cohesion: 0.05
Nodes (26): {closure#2}(), {closure#9}(), {closure#1}(), {closure#1}(), {closure#3}(), MessageAdapter, ReporterScoped, {closure#3}() (+18 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.12
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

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
Cohesion: 0.12
Nodes (5): {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

## Knowledge Gaps
- **131 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `PlayerProfileFactory` to `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `.time`, `CreateContext`, `.instance`, `CreateContext`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `DuelService`, `engagement.php`, `SocialPeople`, `MatchRepository`, `BattleService`, `groups.php`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `SafetyShield`, `CareerQueries`, `.social`, `PushService`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `UserRepository`, `AvatarAdapter`, `InvalidArgumentException`, `NewsArticleWriter`, `OnlineX01`, `BlockService`, `FriendDossier`, `PlayerXp`, `Closure`, `FriendDossier.php`, `MessageAttachments`, `App\Safety\SafetyShield`, `OpenAiModeration`, `FcmTokenRepository`, `FriendNotifier`, `CareerMigrator`, `ContentSnapshot`, `PdcDataImporter`, `PdcDataImporter.php`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.202) - this node is a cross-community bridge._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `RankedLeagues`, `Application`, `.json`, `.input`, `PageController`, `social_db`, `.all`, `.instance`, `UserRepository`, `Router`, `SocialController.php`, `SafetyController`, `FriendRepository`, `PdcDataImporter`, `MatchRepository`, `MomentRepository`, `groups.php`?**
  _High betweenness centrality (0.058) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02402336619204089 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `CreateContext`, `.instance`, `CreateContext`, `SocialController.php`, `SocialService`, `SocialRepository`, `MessageService`, `safety/run.php`, `DuelService`, `BattleService`, `SocialChallenges`, `.input`, `MessageRepository`, `SafetyController`, `BlockService`, `SocialGroupsController.php`, `.edit`, `PlayerProfileFactory`, `Closure`, `App\Safety\SafetyShield`?**
  _High betweenness centrality (0.039) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.0927536231884058 - nodes in this community are weakly interconnected._
- **Should `Request` be split into smaller, more focused modules?**
  _Cohesion score 0.09255831173639392 - nodes in this community are weakly interconnected._