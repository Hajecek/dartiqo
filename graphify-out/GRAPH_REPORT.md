# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 551 files · ~467,017 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6201 nodes · 17098 edges · 276 communities (121 shown, 155 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3370 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `3d8cfe09`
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
- SocialPush
- messages.php
- .all
- .instance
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
- MatchEngine
- safety/run.php
- DuelService
- engagement.php
- SocialPeople
- InvalidArgumentException
- BattleService
- no
- FixtureProvider
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- .json
- ProviderUnavailable
- .input
- TournamentRepository
- SafetyShield
- App\Social\Messages\MessageService
- app.js
- SafetyAdminController
- TextNormalizer
- jn
- social_db
- .time
- .get
- Money
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- engine
- RankingEngine
- .scan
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
- .vote
- CardContext
- RadarAdmin
- .register
- Auth
- ContentSnapshot
- Provider
- SafetyException
- e
- TournamentHub
- NewsArticleWriter
- WatchService
- tournaments/run.php
- App\Core\Database
- n
- .present
- FriendDossier
- PlayerXp
- Database
- SocialService
- Closure
- .create
- FantasyException
- renderRegister
- package.json
- FriendDossier.php
- url
- checkout.js
- ui.php
- BlockService
- MessageAttachments
- same
- App\Social\SocialPeople
- .lobbyOpponent
- LiveMatchPayload
- MatchPayload
- groups.php
- App\Safety\SafetyShield
- .all
- BattleView
- Quarantine
- ApiController
- Cs
- f
- StatsCard
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- PdcDataImporter
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- .fetch
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- MessageInvites
- QuizType
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- .edit
- RateLimit
- .sendToGroup
- sn
- DataValidator
- App\Repositories\OnlineMatchRepository
- 2. Rozhodnutí (ADR)
- e
- 4. Moduly (`app/Career`)
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- Obtížnost kariéry podle úrovně hráče
- .time
- phoneUI
- app-statistics.php
- safety/settings.php
- PlayerMarket
- SocialRepository
- career.js
- keywords.php
- e2e-api.php
- OpenAiResponsesClient
- applyHit
- career_db
- announce-local.sh
- board.js
- SocialNotifications
- RuntimeException
- watch.php
- .show
- FantasyController
- MatchType
- CareerException
- StoryLayers.php
- PresentContext
- TournamentEngine.php
- admin/tournament.php
- .fetchAll
- Router
- TournamentCard
- ProDataImporter
- SocialOpponents
- App\Controllers\Api\SafetyController
- 1. Výchozí stav projektu (analýza)
- MessageAdapter
- AchievementType
- app
- Career Difficulty Scaling Implementation Plan
- SocialPostType
- ChallengeType
- PostType
- MomentType
- FindOpponentType
- ThisOrThatType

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
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `4. Doménové služby` --references--> `DataValidator`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/DataValidator.php
- `6. Fáze 0 – Data Feasibility (výsledek)` --references--> `DataValidator`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/DataValidator.php

## Import Cycles
- None detected.

## Communities (276 total, 155 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.03
Nodes (98): addElements(), ai(), an(), ao(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw(), beforeLayout() (+90 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (97): {closure#10}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}() (+89 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (4): SocialController, SocialGroupsController, SocialMessagesController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (11): 6. Fáze 0 – Data Feasibility (výsledek), {closure#2}(), {closure#3}(), {closure#31}(), {closure#32}(), {closure#38}(), {closure#58}(), {closure#63}() (+3 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.10
Nodes (3): {closure#1}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (50): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+42 more)

### Community 9 - ".all"
Cohesion: 0.16
Nodes (27): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+19 more)

### Community 10 - ".instance"
Cohesion: 0.09
Nodes (23): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), AccountActions (+15 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (12): StoryCleaner, StoryRepository, StoryService, {closure#271}(), {closure#272}(), {closure#273}(), {closure#274}(), {closure#275}() (+4 more)

### Community 12 - "Js"
Cohesion: 0.06
Nodes (8): Ae(), d(), Di(), js(), Js, qs(), Xs(), Y()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.06
Nodes (11): As(), Bn(), _calculateBarValuePixels(), initialize(), Ls(), Ns, g(), Rs() (+3 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.08
Nodes (5): FriendController, PeopleController, FriendController, FriendRepository, FriendNotifier

### Community 17 - "GroupService"
Cohesion: 0.12
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 18 - "va"
Cohesion: 0.06
Nodes (15): _a(), Ci(), Eo, f(), generateLabels(), getCenterPoint(), Hs, ki() (+7 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (6): MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#59}(), {closure#62}()

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (11): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 22 - "safety/run.php"
Cohesion: 0.05
Nodes (34): {closure#8}(), {closure#9}(), SettingsEditor, check(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#14}() (+26 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (24): SocialCareerAchievements, SocialMediaStorage, SocialPeople, SocialPhotoStorage, StoryLayers, CreateContext, {closure#234}(), {closure#236}() (+16 more)

### Community 26 - "InvalidArgumentException"
Cohesion: 0.06
Nodes (7): LiveMatchController, MatchController, GameController, LiveController, View, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.03
Nodes (32): a(), aa(), afterDatasetsUpdate(), bo, buildLookupTable(), buildTicks(), ca(), configure() (+24 more)

### Community 29 - "FixtureProvider"
Cohesion: 0.24
Nodes (16): FixtureProvider, {closure#44}(), {closure#45}(), {closure#46}(), {closure#47}(), {closure#48}(), {closure#49}(), {closure#50}() (+8 more)

### Community 32 - "SocialChallenges"
Cohesion: 0.11
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): AuditLog, {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.08
Nodes (14): CalendarEngine, {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, 2. Rozhodnutí (ADR), ADR‑2: Integrita mezi databázemi v aplikační vrstvě (+6 more)

### Community 37 - "ProviderUnavailable"
Cohesion: 0.03
Nodes (17): BudgetExceeded, Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+9 more)

### Community 38 - ".input"
Cohesion: 0.11
Nodes (27): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+19 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.10
Nodes (6): {closure#1}(), SafetyMaintenance, SafetyShield, RateLimiter, {closure#27}(), {closure#28}()

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.09
Nodes (13): {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}() (+5 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "SafetyAdminController"
Cohesion: 0.21
Nodes (4): SafetyAdminController, app(), tsc_here(), fresh_db()

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "social_db"
Cohesion: 0.18
Nodes (17): {closure#1}(), {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+9 more)

### Community 47 - ".time"
Cohesion: 0.08
Nodes (13): {closure#14}(), {closure#26}(), ForbiddenException, Claims, {closure#1}(), Submissions, Facts, tr_date() (+5 more)

### Community 48 - ".get"
Cohesion: 0.07
Nodes (7): AbstractType, DuelType, PhotoType, TextType, TournamentType, {closure#5}(), {closure#48}()

### Community 49 - "Money"
Cohesion: 0.14
Nodes (4): CategoryEngine, Money, ADR-F4: Peníze jako celé libry v `BIGINT`, {closure#6}()

### Community 50 - "DiscoveryResult"
Cohesion: 0.07
Nodes (9): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, SourceProvider, {closure#1}(), WebsiteImportProvider, SafeHttp (+1 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (32): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+24 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 55 - "engine"
Cohesion: 0.08
Nodes (45): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}(), {closure#18}(), {closure#19}() (+37 more)

### Community 56 - "RankingEngine"
Cohesion: 0.07
Nodes (8): {closure#1}(), CareerStateReader, {closure#1}(), {closure#3}(), {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scan"
Cohesion: 0.14
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.12
Nodes (4): at(), Qs, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (14): be(), ct(), ge(), gs(), ls, ms(), pe(), ps() (+6 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (16): {closure#13}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#24}() (+8 more)

### Community 64 - "SocialPayload"
Cohesion: 0.13
Nodes (3): SocialPayload, {closure#4}(), PollType

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.25
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - ".vote"
Cohesion: 0.13
Nodes (13): {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}(), {closure#35}() (+5 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.09
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (11): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+3 more)

### Community 76 - "SafetyException"
Cohesion: 0.19
Nodes (3): RateLimitedException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.12
Nodes (11): {closure#1}(), tsc_chart(), tsc_detail(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat(), tsc_state() (+3 more)

### Community 78 - "TournamentHub"
Cohesion: 0.07
Nodes (5): TournamentPublicController, Geocoder, JobRunner, Audit, TournamentHub

### Community 79 - "NewsArticleWriter"
Cohesion: 0.29
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.05
Nodes (7): WatchMatchCard, DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}(), WatchService

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "App\Core\Database"
Cohesion: 0.09
Nodes (10): ClubService, Ledger, Fantasy, SeasonService, Audit, IdempotencyStore, RateLimit, Reports (+2 more)

### Community 83 - "n"
Cohesion: 0.06
Nodes (29): b(), bn, ce(), de, Do(), e(), ei(), g() (+21 more)

### Community 87 - "Database"
Cohesion: 0.07
Nodes (5): Database, ApiTokenRepository, FcmTokenRepository, {closure#2}(), {closure#3}()

### Community 88 - "SocialService"
Cohesion: 0.09
Nodes (6): {closure#28}(), SocialService, {closure#35}(), {closure#34}(), {closure#54}(), {closure#95}()

### Community 90 - ".create"
Cohesion: 0.08
Nodes (14): SocialQuotaExceeded, {closure#10}(), {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}(), {closure#260}() (+6 more)

### Community 91 - "FantasyException"
Cohesion: 0.18
Nodes (3): {closure#1}(), FantasyException, Text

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

### Community 100 - "same"
Cohesion: 0.15
Nodes (21): advanceUntilType(), {closure#10}(), {closure#15}(), {closure#17}(), {closure#45}(), {closure#9}(), {closure#11}(), {closure#3}() (+13 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (5): {closure#1}(), MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 102 - ".lobbyOpponent"
Cohesion: 0.06
Nodes (28): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+20 more)

### Community 105 - "groups.php"
Cohesion: 0.03
Nodes (12): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#20}() (+4 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.07
Nodes (9): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, {closure#1}(), Testy, FakeModeration (+1 more)

### Community 107 - ".all"
Cohesion: 0.08
Nodes (4): CareerController, CareerController, PageController, Request

### Community 108 - "BattleView"
Cohesion: 0.15
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 110 - "ApiController"
Cohesion: 0.11
Nodes (8): ApiController, AuthController, DeviceController, {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController, 1. Analýza existujícího projektu

### Community 112 - "f"
Cohesion: 0.21
Nodes (31): fantasy_db(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#23}(), {closure#25}() (+23 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.18
Nodes (14): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#2}(), {closure#3}(), {closure#4}() (+6 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (8): {closure#2}(), MessageRepository, MessageRules, {closure#15}(), {closure#45}(), {closure#63}(), {closure#72}(), {closure#73}()

### Community 121 - ".fetch"
Cohesion: 0.05
Nodes (28): {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}(), ManagerLevel, DataProvider, {closure#2}() (+20 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.12
Nodes (4): MomentController, MomentRepository, MomentPayload, MomentStorage

### Community 128 - "UserRepository"
Cohesion: 0.10
Nodes (3): ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 135 - "sn"
Cohesion: 0.33
Nodes (3): nn(), on(), sn

### Community 137 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.09
Nodes (3): {closure#1}(), MatchStats, OnlinePresence

### Community 138 - "2. Rozhodnutí (ADR)"
Cohesion: 0.09
Nodes (20): Schemas, 10. Provoz, 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa (+12 more)

### Community 139 - "e"
Cohesion: 0.10
Nodes (17): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_ago() (+9 more)

### Community 140 - "4. Moduly (`app/Career`)"
Cohesion: 0.06
Nodes (11): CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, CareerWorld, FinanceEngine, PlayerProfileFactory, SeasonCloser (+3 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.13
Nodes (6): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 153 - "SocialRepository"
Cohesion: 0.04
Nodes (17): SocialRepository, {closure#12}(), {closure#33}(), {closure#40}(), {closure#42}(), {closure#18}(), {closure#19}(), {closure#20}() (+9 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "OpenAiResponsesClient"
Cohesion: 0.14
Nodes (3): OpenAiResponsesClient, OpenAiWebSearchProvider, 4. Doménové služby

### Community 163 - "career_db"
Cohesion: 0.11
Nodes (27): CareerMigrator, career_db(), {closure#2}(), {closure#28}(), {closure#29}(), {closure#3}(), {closure#37}(), {closure#38}() (+19 more)

### Community 173 - "RuntimeException"
Cohesion: 0.18
Nodes (3): BudgetExceeded, ProviderUnavailable, {closure#1}()

### Community 234 - "watch.php"
Cohesion: 0.09
Nodes (7): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 235 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (22): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+14 more)

### Community 242 - "TournamentEngine.php"
Cohesion: 0.05
Nodes (9): {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#7}(), {closure#8}() (+1 more)

### Community 257 - ".fetchAll"
Cohesion: 0.11
Nodes (5): CareerPhotos, CareerQueries, {closure#5}(), {closure#3}(), Notifier

### Community 260 - "TournamentCard"
Cohesion: 0.20
Nodes (3): TournamentCard, TournamentShare, {closure#47}()

### Community 262 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 264 - "App\Controllers\Api\SafetyController"
Cohesion: 0.13
Nodes (5): {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 265 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

### Community 268 - "app"
Cohesion: 0.38
Nodes (5): asset(), auth(), bot_photo(), tournaments_db(), url()

### Community 269 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

## Knowledge Gaps
- **155 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `.fetchAll`, `OnlineMatchRepository`, `social/run.php`, `TournamentEngine`, `SocialOpponents`, `App\Controllers\Api\SafetyController`, `App\Repositories\OnlineMatchRepository`, `2. Rozhodnutí (ADR)`, `MessageAdapter`, `4. Moduly (`app/Career`)`, `.instance`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `MatchRepository.php`, `NewsArticleWriter.php`, `MatchEngine`, `DuelService`, `engagement.php`, `SocialRepository`, `InvalidArgumentException`, `BattleService`, `SocialPeople`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `career_db`, `SafetyShield`, `SocialNotifications`, `SafetyAdminController`, `PushService`, `RankingEngine`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `ContentSnapshot`, `SafetyException`, `NewsArticleWriter`, `App\Core\Database`, `FriendDossier`, `PlayerXp`, `Closure`, `FriendDossier.php`, `BlockService`, `App\Social\SocialPeople`, `groups.php`, `App\Safety\SafetyShield`, `Quarantine`, `ApiController`, `CareerException`, `StatsCard`, `TournamentEngine.php`, `PdcDataImporter`, `4. Moduly (`app/Career`)`, `.fetch`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `MessageInvites`?**
  _High betweenness centrality (0.222) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.02586206896551724 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `Router`, `same`, `SafetyShield`, `Auth`, `groups.php`, `2. Rozhodnutí (ADR)`, `.all`, `app`, `SafetyAdminController`, `CareerException`, `ApiController`, `App\Safety\SafetyShield`, `TournamentHub`, `PushService`, `Database`, `safety/run.php`, `MomentRepository`?**
  _High betweenness centrality (0.045) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02402336619204089 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `UserRepository`, `Application`, `.requireUser`, `.json`, `Router`, `.input`, `.register`, `.all`, `.instance`, `SafetyAdminController`, `SocialController.php`, `ApiController`, `CareerException`, `FriendRepository`, `MatchRepository.php`, `PdcDataImporter`, `InvalidArgumentException`, `MomentRepository`?**
  _High betweenness centrality (0.043) - this node is a cross-community bridge._