# Graph Report - dart-messaging  (2026-12-16)

## Corpus Check
- 427 files · ~385,884 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 5232 nodes · 14182 edges · 252 communities (105 shown, 147 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 2838 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `c9559e24`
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
- .instance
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
- App\Core\Database
- CareerQueries.php
- CreateContext
- PdcDataImporter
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
- SocialNotFound
- SocialPayload
- SocialService.php
- Application
- .edit
- App\Repositories\OnlineMatchRepository
- groups.php
- CardContext
- .social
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
- App\Social\Messages\MessageService
- ModerationProvider
- LiveMatchPayload
- MatchPayload
- MessageCard
- MessageCards
- PresentContext
- BattleView
- Eo
- CheckoutCard
- Cs
- CareerMigrator
- WatchProvider
- DuelChallenges
- career_db
- QuizType
- 1. Výchozí stav projektu (analýza)
- ranked-ui.php
- CareerDiagnostics
- Router
- .fetch
- intro
- En
- MomentRepository
- TrustCenter.php
- VisitSimulator
- LeagueRepository
- player-games.php
- app-career.php
- public/dashboard.php
- MatchStats
- helpers.php
- AchievementType
- ChallengeType
- SafetyController
- MessageInvites
- .summary
- FindOpponentType
- ThisOrThatType
- career/_helpers.php
- app-nav.php
- MessageCards.php
- OpenAiModeration
- Obtížnost kariéry podle úrovně hráče
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- OnlineX01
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
- CheckoutCoach
- LeagueSchedule
- DartiqoLiveProvider
- .present
- CheckoutSolver
- .canMessage
- DuelType
- Dartiqo Career – roadmapa
- MomentPayload
- LeagueCard
- QualificationEngine.php
- .like
- {closure#53}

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
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php

## Import Cycles
- None detected.

## Communities (252 total, 147 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (91): {closure#10}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}() (+83 more)

### Community 3 - "Request"
Cohesion: 0.09
Nodes (3): SocialController, Request, FileResponse

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.06
Nodes (15): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+7 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.09
Nodes (4): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - "CreateContext"
Cohesion: 0.06
Nodes (17): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, CreateContext, PostType (+9 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (50): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+42 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (29): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+21 more)

### Community 11 - "TournamentEngine.php"
Cohesion: 0.04
Nodes (8): {closure#4}(), {closure#1}(), {closure#3}(), SeasonCloser, {closure#7}(), {closure#8}(), GameDate, {closure#6}()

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
Cohesion: 0.21
Nodes (3): DartAI, MatchSimulator, DeterministicRandom

### Community 16 - "SocialService"
Cohesion: 0.07
Nodes (11): {closure#28}(), SocialService, {closure#34}(), {closure#186}(), {closure#187}(), {closure#20}(), {closure#48}(), {closure#51}() (+3 more)

### Community 17 - "SocialRepository"
Cohesion: 0.04
Nodes (13): {closure#2}(), {closure#1}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+5 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "FriendRepository"
Cohesion: 0.10
Nodes (3): FriendController, FriendController, FriendRepository

### Community 20 - "MessageService"
Cohesion: 0.09
Nodes (4): {closure#6}(), MessageService, {closure#48}(), {closure#59}()

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (32): {closure#8}(), {closure#9}(), SettingsEditor, check(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#2}() (+24 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (20): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+12 more)

### Community 26 - "MatchRepository"
Cohesion: 0.08
Nodes (7): LiveMatchController, MatchController, GameController, LiveController, View, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 30 - ".instance"
Cohesion: 0.09
Nodes (17): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), AccountActions, AppealService (+9 more)

### Community 32 - "SocialChallenges"
Cohesion: 0.12
Nodes (6): ChallengeRecorder, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.15
Nodes (8): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, {closure#45}(), {closure#57}(), {closure#61}()

### Community 36 - ".json"
Cohesion: 0.15
Nodes (4): ApiController, DeviceController, OnlineMatchController, RankedController

### Community 37 - "same"
Cohesion: 0.11
Nodes (41): {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}() (+33 more)

### Community 38 - ".input"
Cohesion: 0.05
Nodes (47): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#2}(), {closure#3}() (+39 more)

### Community 39 - "StoryService"
Cohesion: 0.06
Nodes (20): SocialQuotaExceeded, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+12 more)

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (8): {closure#1}(), ModerationState, SafetyMaintenance, SafetyShield, RateLimiter, {closure#1}(), {closure#26}(), {closure#27}()

### Community 41 - "MessageRepository"
Cohesion: 0.05
Nodes (9): MessageRepository, {closure#15}(), {closure#63}(), {closure#72}(), {closure#73}(), {closure#13}(), {closure#6}(), {closure#7}() (+1 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.05
Nodes (42): {closure#29}(), {closure#30}(), {closure#5}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#162}() (+34 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - "CareerQueries.php"
Cohesion: 0.12
Nodes (5): {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 48 - "CreateContext"
Cohesion: 0.09
Nodes (4): AbstractType, MatchType, PhotoType, TextType

### Community 49 - "PdcDataImporter"
Cohesion: 0.10
Nodes (6): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, PdcDatasetValidator, 5a. Data a simulační hodnoty

### Community 52 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.16
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.09
Nodes (28): {closure#1}(), {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}() (+20 more)

### Community 56 - ".fetchAll"
Cohesion: 0.07
Nodes (8): {closure#1}(), CareerPhotos, CareerQueries, CareerStateReader, {closure#5}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scanVideo"
Cohesion: 0.15
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (13): {closure#10}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#22}(), {closure#25}(), {closure#26}() (+5 more)

### Community 62 - "PlayerStats"
Cohesion: 0.12
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "SocialNotFound"
Cohesion: 0.09
Nodes (15): {closure#1}(), {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#17}() (+7 more)

### Community 65 - "SocialService.php"
Cohesion: 0.06
Nodes (4): {closure#12}(), {closure#4}(), {closure#5}(), {closure#9}()

### Community 67 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.16
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 69 - "groups.php"
Cohesion: 0.05
Nodes (7): {closure#10}(), {closure#11}(), {closure#32}(), {closure#34}(), {closure#35}(), {closure#38}(), {closure#39}()

### Community 71 - ".social"
Cohesion: 0.20
Nodes (7): {closure#6}(), {closure#7}(), KeywordRepository, {closure#53}(), {closure#54}(), {closure#55}(), {closure#56}()

### Community 72 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 73 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (12): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+4 more)

### Community 76 - ".vote"
Cohesion: 0.11
Nodes (15): SocialPostTypes, {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}() (+7 more)

### Community 77 - "e"
Cohesion: 0.14
Nodes (15): e(), {closure#1}(), tsc_chart(), tsc_csrf(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager() (+7 more)

### Community 78 - "battles.php"
Cohesion: 0.09
Nodes (7): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 82 - "LeagueService.php"
Cohesion: 0.10
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "SafetyException"
Cohesion: 0.13
Nodes (5): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 89 - "PlayerProfileFactory"
Cohesion: 0.10
Nodes (11): CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration (+3 more)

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
Nodes (12): CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, SaveGameEngine, WorldGenerator, CareerAccess, Database (+4 more)

### Community 100 - "App\Social\Messages\MessageService"
Cohesion: 0.09
Nodes (6): {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#1}(), {closure#2}()

### Community 102 - "ModerationProvider"
Cohesion: 0.15
Nodes (4): ModerationProvider, ProviderUnavailable, Testy, FakeModeration

### Community 106 - "MessageCards"
Cohesion: 0.16
Nodes (3): MessageCards, {closure#1}(), {closure#14}()

### Community 107 - "PresentContext"
Cohesion: 0.10
Nodes (3): PresentContext, SocialPostType, VotingType

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 112 - "CareerMigrator"
Cohesion: 0.23
Nodes (5): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 113 - "WatchProvider"
Cohesion: 0.13
Nodes (3): UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 115 - "career_db"
Cohesion: 0.20
Nodes (22): career_db(), {closure#10}(), {closure#28}(), {closure#29}(), {closure#37}(), {closure#38}(), {closure#44}(), {closure#60}() (+14 more)

### Community 117 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.17
Nodes (10): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze (+2 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.11
Nodes (11): CareerDiagnostics, 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, ADR‑3: Migrace jen pro kariérní DB, ADR‑4: Virtuální čas, ADR‑5: Ukládání, souběh a idempotence, ADR‑6: Referenční data PDC vs. herní svět (+3 more)

### Community 121 - ".fetch"
Cohesion: 0.06
Nodes (15): MessageAdapter, ReporterScoped, {closure#3}(), StrikeService, {closure#1}(), {closure#2}(), {closure#3}(), {closure#10}() (+7 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.14
Nodes (3): MomentController, MomentRepository, MomentStorage

### Community 128 - "LeagueRepository"
Cohesion: 0.14
Nodes (3): LeagueRepository, {closure#5}(), {closure#9}()

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "helpers.php"
Cohesion: 0.27
Nodes (8): {closure#1}(), asset(), auth(), bot_photo(), db(), load_env_file(), record_challenge_match(), url()

### Community 136 - "SafetyController"
Cohesion: 0.21
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 144 - "OpenAiModeration"
Cohesion: 0.15
Nodes (4): OpenAiModeration, OpenAiTranscriber, ProviderRejected, {closure#13}()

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

### Community 242 - "Dartiqo Career – roadmapa"
Cohesion: 0.22
Nodes (9): Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness, Rizika a závislosti zjištěné při analýze (+1 more)

### Community 247 - ".like"
Cohesion: 0.33
Nodes (4): {closure#18}(), {closure#19}(), {closure#42}(), {closure#60}()

### Community 249 - "{closure#53}"
Cohesion: 0.50
Nodes (3): advanceUntilType(), {closure#53}(), {closure#54}()

## Knowledge Gaps
- **147 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `CreateContext`, `MessageInvites`, `BlockService`, `TournamentEngine.php`, `MessageCards.php`, `OpenAiModeration`, `SocialRepository`, `FriendRepository`, `MatchEngine`, `OnlineX01`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `.instance`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `StoryService`, `SafetyShield`, `App\Core\Database`, `CareerQueries.php`, `PdcDataImporter`, `PushService`, `.fetchAll`, `PlayerStats`, `SocialNotFound`, `Application`, `App\Repositories\OnlineMatchRepository`, `.social`, `UserRepository`, `App\Safety\SafetyShield`, `PairStreaks`, `NewsArticleWriter`, `SafetyException`, `FriendDossier`, `PlayerXp`, `PlayerProfileFactory`, `FriendDossier.php`, `Closure`, `MessageCards`, `CareerMigrator`, `InvalidArgumentException`, `1. Výchozí stav projektu (analýza)`, `QualificationEngine.php`, `CareerDiagnostics`, `.fetch`, `App\Career\Support\CareerMigrator`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.170) - this node is a cross-community bridge._
- **Are the 5 inferred relationships involving `MessageRepository` (e.g. with `{closure#12}()` and `{closure#9}()`) actually correct?**
  _`MessageRepository` has 5 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `Application`, `.json`, `.fetchAll`, `.input`, `SafetyController`, `UserRepository`, `.all`, `SocialController.php`, `Throwable`, `FriendRepository`, `PageController`, `Router`, `MatchRepository`, `SafetyAdminController`, `MomentRepository`, `.instance`?**
  _High betweenness centrality (0.068) - this node is a cross-community bridge._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.024764150943396228 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `Database`, `Request`, `same`, `SafetyShield`, `messages.php`, `battles.php`, `Throwable`, `CareerDiagnostics`, `1. Výchozí stav projektu (analýza)`, `safety/run.php`, `Auth`, `Router`, `engagement.php`, `MomentRepository`?**
  _High betweenness centrality (0.041) - this node is a cross-community bridge._
- **Should `OnlineMatchRepository` be split into smaller, more focused modules?**
  _Cohesion score 0.10144927536231885 - nodes in this community are weakly interconnected._