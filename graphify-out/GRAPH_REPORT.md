# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 550 files · ~465,762 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6190 nodes · 17048 edges · 258 communities (116 shown, 142 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3351 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `1af650d7`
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
- .instance
- messages.php
- .all
- .social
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
- MatchRepository
- BattleService
- no
- SocialPush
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
- MessageRepository
- app.js
- SafetyAdminController
- TextNormalizer
- jn
- n
- Notifier
- .get
- PlayerProfileFactory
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
- SocialPayload
- SocialService.php
- Application
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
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
- WatchMatchCard
- tournaments/run.php
- App\Core\Database
- bn
- .present
- FriendDossier
- PlayerXp
- Provider
- SocialService
- Closure
- SocialMediaStorage
- WatchService
- renderRegister
- package.json
- FriendDossier.php
- url
- checkout.js
- ui.php
- .transaction
- MessageAttachments
- same
- App\Social\SocialPeople
- ModerationProvider
- LiveMatchPayload
- MatchPayload
- groups.php
- Database
- .all
- BattleView
- WatchProviders
- App\Controllers\Api\SocialWatchController
- Cs
- fantasy/run.php
- DartiqoLiveProvider
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- PdcDataImporter.php
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- .fetch
- intro
- En
- MomentRepository
- WatchProvider
- UnconfiguredProProvider
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- .edit
- .time
- .sendToGroup
- DataValidator
- App\Controllers\Api\MatchController
- 2. Rozhodnutí (ADR)
- e
- BlockService
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- Obtížnost kariéry podle úrovně hráče
- .time
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- CareerQueries.php
- SocialRepository
- career.js
- keywords.php
- e2e-api.php
- FantasyDataCollector
- applyHit
- announce-local.sh
- board.js
- RuntimeException
- CheckoutCoach
- .show
- FantasyController
- 4. Doménové služby
- Quarantine
- TournamentEngine.php
- admin/tournament.php
- Router
- .insert
- Career Difficulty Scaling Implementation Plan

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
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php

## Import Cycles
- None detected.

## Communities (258 total, 142 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (118): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+110 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (5): SafetyController, SocialController, SocialGroupsController, SocialMessagesController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (23): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+15 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.07
Nodes (6): CareerChronicle, CareerRules, FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - ".instance"
Cohesion: 0.08
Nodes (19): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), AccountActions (+11 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (43): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+35 more)

### Community 9 - ".all"
Cohesion: 0.16
Nodes (27): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+19 more)

### Community 10 - ".social"
Cohesion: 0.22
Nodes (7): {closure#6}(), {closure#7}(), KeywordRepository, {closure#54}(), {closure#55}(), {closure#56}(), {closure#57}()

### Community 11 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (21): SocialQuotaExceeded, StoryRepository, StoryService, {closure#17}(), {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}() (+13 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (50): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+42 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.09
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.10
Nodes (3): FriendController, FriendController, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.14
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.08
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (16): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}() (+8 more)

### Community 21 - "MatchEngine"
Cohesion: 0.06
Nodes (20): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 7. Provoz, Dartiqo Career – architektura, Dartiqo Career – roadmapa (+12 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (28): check(), {closure#1}(), {closure#14}(), {closure#16}(), {closure#2}(), {closure#26}(), {closure#3}(), {closure#32}() (+20 more)

### Community 23 - "DuelService"
Cohesion: 0.10
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (19): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 26 - "MatchRepository"
Cohesion: 0.05
Nodes (11): LiveMatchController, MatchController, {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), GameController, LiveController (+3 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 31 - "TrustCenter"
Cohesion: 0.13
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.10
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): AuditLog, {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.07
Nodes (10): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+2 more)

### Community 36 - ".json"
Cohesion: 0.14
Nodes (5): ApiController, DeviceController, OnlineMatchController, RankedController, 1. Analýza existujícího projektu

### Community 37 - "ProviderUnavailable"
Cohesion: 0.04
Nodes (15): BudgetExceeded, Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+7 more)

### Community 38 - ".input"
Cohesion: 0.10
Nodes (27): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+19 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.06
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (8): {closure#1}(), SafetyMaintenance, SafetyShield, {closure#27}(), {closure#28}(), {closure#36}(), {closure#37}(), {closure#38}()

### Community 41 - "MessageRepository"
Cohesion: 0.08
Nodes (13): {closure#2}(), {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+5 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 48 - ".get"
Cohesion: 0.03
Nodes (15): AbstractType, AchievementType, ChallengeType, DuelType, FindOpponentType, MatchType, MomentType, PhotoType (+7 more)

### Community 49 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (6): {closure#2}(), CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (11): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, SearchProvider, SerpAPIProvider, SourceProvider, {closure#1}() (+3 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (35): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+27 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.07
Nodes (36): CareerMigrator, {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#2}() (+28 more)

### Community 56 - ".fetchAll"
Cohesion: 0.06
Nodes (11): CareerPhotos, CareerQueries, {closure#7}(), {closure#5}(), {closure#3}(), {closure#2}(), {closure#3}(), QualificationEngine (+3 more)

### Community 57 - ".scan"
Cohesion: 0.15
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.06
Nodes (18): {closure#11}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#23}(), {closure#25}(), {closure#26}() (+10 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "SocialPayload"
Cohesion: 0.06
Nodes (7): SocialPayload, {closure#4}(), PollType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (4): {closure#12}(), {closure#31}(), {closure#9}(), SocialPostTypes

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.13
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.07
Nodes (14): {closure#3}(), TournamentAdminController, app(), asset(), auth(), bot_photo(), tournaments_db(), url() (+6 more)

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (15): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter (+7 more)

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "SafetyException"
Cohesion: 0.16
Nodes (4): ContentRejectedException, ForbiddenException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.12
Nodes (11): {closure#1}(), tsc_chart(), tsc_detail(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat(), tsc_state() (+3 more)

### Community 78 - "TournamentHub"
Cohesion: 0.06
Nodes (7): TournamentPublicController, TournamentCard, TournamentType, TournamentShare, JobRunner, TournamentHub, {closure#47}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "App\Core\Database"
Cohesion: 0.05
Nodes (15): Ledger, Fantasy, PlayerMarket, CategoryEngine, SeasonService, Audit, IdempotencyStore, RateLimit (+7 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.06
Nodes (24): {closure#28}(), SocialService, {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#179}(), {closure#202}() (+16 more)

### Community 90 - "SocialMediaStorage"
Cohesion: 0.07
Nodes (16): {closure#48}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, CreateContext, PostType, {closure#10}() (+8 more)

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

### Community 98 - ".transaction"
Cohesion: 0.13
Nodes (4): ClubService, {closure#33}(), {closure#40}(), {closure#42}()

### Community 100 - "same"
Cohesion: 0.12
Nodes (56): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#21}() (+48 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (5): {closure#1}(), {closure#2}(), MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "ModerationProvider"
Cohesion: 0.14
Nodes (4): ModerationProvider, ProviderUnavailable, Testy, FakeModeration

### Community 105 - "groups.php"
Cohesion: 0.03
Nodes (12): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+4 more)

### Community 106 - "Database"
Cohesion: 0.07
Nodes (8): DartiqoStatsReader, Database, ApiTokenRepository, OpenAiModeration, OpenAiTranscriber, ProviderRejected, RateLimiter, {closure#13}()

### Community 107 - ".all"
Cohesion: 0.08
Nodes (4): CareerController, CareerController, PageController, Request

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 110 - "App\Controllers\Api\SocialWatchController"
Cohesion: 0.39
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController

### Community 112 - "fantasy/run.php"
Cohesion: 0.07
Nodes (49): FixtureProvider, fantasy_db(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#2}() (+41 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.11
Nodes (18): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#2}(), {closure#3}(), {closure#4}() (+10 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.11
Nodes (11): CareerDiagnostics, 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, ADR‑3: Migrace jen pro kariérní DB, ADR‑4: Virtuální čas, ADR‑5: Ukládání, souběh a idempotence, ADR‑6: Referenční data PDC vs. herní svět (+3 more)

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (18): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}() (+10 more)

### Community 121 - ".fetch"
Cohesion: 0.05
Nodes (24): {closure#1}(), ManagerLevel, {closure#2}(), RateLimitedException, {closure#3}(), StrikeService, {closure#1}(), {closure#2}() (+16 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.12
Nodes (4): MomentController, MomentRepository, MomentPayload, MomentStorage

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 133 - ".time"
Cohesion: 0.10
Nodes (9): {closure#28}(), Claims, {closure#1}(), Submissions, Facts, {closure#14}(), {closure#15}(), {closure#16}() (+1 more)

### Community 134 - ".sendToGroup"
Cohesion: 0.18
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 138 - "2. Rozhodnutí (ADR)"
Cohesion: 0.10
Nodes (18): 10. Provoz, 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa, ADR-F10: Server rozhoduje, klient zobrazuje (+10 more)

### Community 139 - "e"
Cohesion: 0.10
Nodes (17): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_ago() (+9 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.14
Nodes (5): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 151 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 153 - "SocialRepository"
Cohesion: 0.05
Nodes (12): SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}(), {closure#51}() (+4 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "FantasyDataCollector"
Cohesion: 0.08
Nodes (12): DataProvider, {closure#1}(), FantasyDataCollector, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), ADR-F9: GPT jen sbírá data, nikdy nerozhoduje (+4 more)

### Community 173 - "RuntimeException"
Cohesion: 0.18
Nodes (3): BudgetExceeded, ProviderUnavailable, {closure#1}()

### Community 234 - "CheckoutCoach"
Cohesion: 0.11
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 235 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 239 - "4. Doménové služby"
Cohesion: 0.12
Nodes (3): {closure#3}(), FantasyException, Text

### Community 261 - ".insert"
Cohesion: 0.10
Nodes (6): {closure#2}(), ProDataImporter, {closure#2}(), {closure#1}(), {closure#3}(), {closure#1}()

### Community 269 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

## Knowledge Gaps
- **142 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `social/run.php`, `OnlineMatchRepository`, `.fetchAll`, `TournamentEngine`, `.insert`, `.instance`, `2. Rozhodnutí (ADR)`, `.social`, `BlockService`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `MatchEngine`, `safety/run.php`, `CareerQueries.php`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `SocialRepository`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `.json`, `SafetyShield`, `PlayerProfileFactory`, `PushService`, `engine`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `App\Safety\SafetyShield`, `NewsArticleWriter`, `App\Core\Database`, `FriendDossier`, `PlayerXp`, `Closure`, `SocialMediaStorage`, `FriendDossier.php`, `.transaction`, `App\Social\SocialPeople`, `groups.php`, `Quarantine`, `TournamentEngine.php`, `PdcDataImporter.php`, `4. Moduly (`app/Career`)`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.174) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `UserRepository`, `RankedLeagues`, `Application`, `.requireUser`, `.json`, `.fetchAll`, `.input`, `.instance`, `Router`, `.all`, `SafetyAdminController`, `SocialController.php`, `PdcDataImporter`, `FriendRepository`, `tournaments/run.php`, `MatchRepository`, `MomentRepository`, `TrustCenter`?**
  _High betweenness centrality (0.045) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02077001013171226 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `.requireUser`, `.edit`, `SocialMediaStorage`, `BlockService`, `SocialController.php`, `DuelService`, `SocialRepository`, `BattleService`, `SocialPush`, `.input`, `tournaments/run.php`, `SocialService`, `Closure`, `SocialMediaStorage`, `App\Social\SocialPeople`, `Database`, `App\Controllers\Api\SocialWatchController`, `MessageRepository`?**
  _High betweenness centrality (0.044) - this node is a cross-community bridge._