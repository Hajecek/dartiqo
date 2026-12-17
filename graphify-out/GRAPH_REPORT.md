# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 549 files · ~464,968 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 12 file(s) not represented in the graph (top: (none) 10, .example 1, .plist 1)

## Summary
- 6186 nodes · 17035 edges · 274 communities (118 shown, 156 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3342 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `9c195e1d`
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
- .vote
- messages.php
- SocialPush
- .social
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- FriendRepository
- .transaction
- va
- Request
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
- .lobbyOpponent
- TextNormalizer
- jn
- n
- .fetchAll
- CreateContext
- AbstractCard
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
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
- InvalidArgumentException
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
- App\Core\Database
- bn
- .present
- FriendDossier
- PlayerXp
- SafetyAdminController
- SocialService
- GroupService
- SocialMediaStorage
- social_db
- renderRegister
- package.json
- FriendDossier.php
- url
- checkout.js
- ui.php
- SocialOpponents
- MessageAttachments
- same
- App\Social\SocialPeople
- OpenAiModeration
- LiveMatchPayload
- MatchPayload
- watch.php
- Database
- .all
- BattleView
- PlayerProfileFactory
- ChallengeType
- Cs
- fantasy/run.php
- WatchProvider
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- PageController
- ranked-ui.php
- CareerDiagnostics
- MessageRepository
- .fetch
- intro
- En
- MomentRepository
- FindOpponentType
- ThisOrThatType
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- .edit
- .time
- .sendToGroup
- PresentContext
- DataValidator
- App\Controllers\Api\MatchController
- 2. Rozhodnutí (ADR)
- e
- BlockService
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- TournamentType
- Obtížnost kariéry podle úrovně hráče
- .time
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- CareerQueries.php
- .comment
- career.js
- keywords.php
- e2e-api.php
- applyHit
- .get
- announce-local.sh
- board.js
- AchievementType
- RuntimeException
- CheckoutCoach
- .show
- FantasyController
- Claims
- Provider
- PostAdapter.php
- 1. Výchozí stav projektu (analýza)
- admin/tournament.php
- QuizType
- Router
- DuelType
- SocialPostType
- WatchMatchCard
- WatchProviders
- PdcDataImporter.php
- MomentType
- WatchProvider
- UnconfiguredProProvider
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
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php

## Import Cycles
- None detected.

## Communities (274 total, 156 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.03
Nodes (87): {closure#10}(), {closure#103}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}() (+79 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (13): ApiController, {closure#9}(), SafetyController, SocialGroupsController, SocialMessagesController, {closure#1}(), {closure#2}(), {closure#3}() (+5 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - ".fetchAll"
Cohesion: 0.05
Nodes (15): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+7 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.10
Nodes (3): {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - ".vote"
Cohesion: 0.13
Nodes (13): {closure#101}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}(), {closure#33}(), {closure#35}() (+5 more)

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (58): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#10}() (+50 more)

### Community 10 - ".social"
Cohesion: 0.21
Nodes (7): {closure#6}(), {closure#7}(), KeywordRepository, {closure#54}(), {closure#55}(), {closure#56}(), {closure#57}()

### Community 11 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (19): StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}(), {closure#260}() (+11 more)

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
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`), {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, View, FriendRepository

### Community 17 - ".transaction"
Cohesion: 0.10
Nodes (6): DataProvider, {closure#1}(), FantasyDataCollector, {closure#33}(), {closure#40}(), {closure#42}()

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (6): MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#59}(), {closure#72}()

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (11): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 22 - "safety/run.php"
Cohesion: 0.05
Nodes (39): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), AccountActions (+31 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.06
Nodes (22): {closure#35}(), {closure#36}(), SocialNotifications, SocialPeople, StoryLayers, SocialPostTypes, {closure#236}(), {closure#237}() (+14 more)

### Community 26 - "MatchRepository"
Cohesion: 0.08
Nodes (7): DeviceController, LiveMatchController, MatchController, GameController, LiveController, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "career_db"
Cohesion: 0.16
Nodes (24): career_db(), {closure#10}(), {closure#28}(), {closure#38}(), {closure#44}(), {closure#7}(), {closure#8}(), row() (+16 more)

### Community 30 - "FantasySettings"
Cohesion: 0.08
Nodes (6): BudgetExceeded, OpenAiResponsesClient, OpenAiWebSearchProvider, ProviderUnavailable, UsageMeter, FantasySettings

### Community 31 - "TrustCenter"
Cohesion: 0.13
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.11
Nodes (9): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, record_challenge_match(), {closure#188}(), {closure#189}() (+1 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (5): DecisionEngine, ImageInspector, SafetySettings, Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.05
Nodes (12): {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, {closure#7}() (+4 more)

### Community 37 - "ProviderUnavailable"
Cohesion: 0.04
Nodes (12): Cache, Extractor, OpenAiClient, ProviderRegistry, FacebookDiscoveryProvider, OpenAIWebSearchProvider, PosterVisionProvider, RSSImportProvider (+4 more)

### Community 38 - ".input"
Cohesion: 0.11
Nodes (28): {closure#1}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+20 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.11
Nodes (6): ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), TournamentRepository

### Community 40 - "SafetyShield"
Cohesion: 0.10
Nodes (7): ReportService, SafetyMaintenance, SafetyShield, RateLimiter, {closure#27}(), {closure#28}(), {closure#29}()

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (12): {closure#2}(), {closure#4}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}() (+4 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - ".lobbyOpponent"
Cohesion: 0.07
Nodes (27): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+19 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.09
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 47 - ".fetchAll"
Cohesion: 0.07
Nodes (7): CareerPhotos, CareerQueries, {closure#7}(), {closure#5}(), {closure#3}(), PairStreaks, Notifier

### Community 48 - "CreateContext"
Cohesion: 0.11
Nodes (5): AbstractType, CreateContext, MatchType, PostType, {closure#234}()

### Community 49 - "AbstractCard"
Cohesion: 0.08
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (13): DiscoveryResult, {closure#1}(), HtmlText, ApifyProvider, CalendarImportProvider, SearchProvider, SerpAPIProvider, SourceProvider (+5 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.06
Nodes (28): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+20 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.15
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.10
Nodes (25): CareerMigrator, {closure#12}(), {closure#2}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}() (+17 more)

### Community 56 - ".fetchAll"
Cohesion: 0.10
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (19): {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}() (+11 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.12
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 69 - "InvalidArgumentException"
Cohesion: 0.08
Nodes (9): {closure#5}(), {closure#6}(), {closure#7}(), AuditLog, {closure#1}(), {closure#1}(), ModerationState, StrikeService (+1 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.09
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 74 - "App\Safety\SafetyShield"
Cohesion: 0.03
Nodes (13): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter (+5 more)

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "SafetyException"
Cohesion: 0.10
Nodes (5): ContentRejectedException, RateLimitedException, RestrictedException, SafetyException, {closure#1}()

### Community 77 - "e"
Cohesion: 0.12
Nodes (11): {closure#1}(), tsc_chart(), tsc_detail(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat(), tsc_state() (+3 more)

### Community 78 - "TournamentHub"
Cohesion: 0.06
Nodes (7): TournamentPublicController, TournamentCard, TournamentShare, Geocoder, JobRunner, TournamentHub, {closure#47}()

### Community 79 - "NewsArticleWriter"
Cohesion: 0.29
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+35 more)

### Community 82 - "App\Core\Database"
Cohesion: 0.07
Nodes (13): ClubService, Ledger, Fantasy, PlayerMarket, CategoryEngine, SeasonService, Audit, IdempotencyStore (+5 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "SafetyAdminController"
Cohesion: 0.18
Nodes (9): SafetyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), tournaments_db(), url() (+1 more)

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (24): SocialRepository, {closure#12}(), {closure#28}(), SocialService, {closure#35}(), {closure#157}(), {closure#158}(), {closure#159}() (+16 more)

### Community 89 - "GroupService"
Cohesion: 0.10
Nodes (5): {closure#1}(), {closure#5}(), {closure#6}(), GroupService, SocialNotFound

### Community 90 - "SocialMediaStorage"
Cohesion: 0.08
Nodes (12): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, {closure#10}(), {closure#11}(), {closure#12}(), {closure#275}() (+4 more)

### Community 91 - "social_db"
Cohesion: 0.15
Nodes (14): {closure#10}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+6 more)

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

### Community 98 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 100 - "same"
Cohesion: 0.10
Nodes (41): advanceUntilType(), {closure#1}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+33 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (5): {closure#1}(), MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 102 - "OpenAiModeration"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 105 - "watch.php"
Cohesion: 0.09
Nodes (4): {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 106 - "Database"
Cohesion: 0.06
Nodes (6): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository, OpenAiTranscriber, MessageInvites

### Community 107 - ".all"
Cohesion: 0.07
Nodes (31): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+23 more)

### Community 108 - "BattleView"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "PlayerProfileFactory"
Cohesion: 0.06
Nodes (12): {closure#2}(), CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, CareerWorld, FinanceEngine, PlayerProfileFactory (+4 more)

### Community 112 - "fantasy/run.php"
Cohesion: 0.07
Nodes (50): FixtureProvider, fantasy_db(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#2}() (+42 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.11
Nodes (18): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#2}(), {closure#3}(), {closure#4}() (+10 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "CareerDiagnostics"
Cohesion: 0.11
Nodes (12): CareerDiagnostics, 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, ADR‑3: Migrace jen pro kariérní DB, ADR‑4: Virtuální čas, ADR‑5: Ukládání, souběh a idempotence, ADR‑6: Referenční data PDC vs. herní svět (+4 more)

### Community 120 - "MessageRepository"
Cohesion: 0.08
Nodes (5): MessageRepository, MessageRules, {closure#15}(), {closure#63}(), {closure#73}()

### Community 121 - ".fetch"
Cohesion: 0.04
Nodes (24): {closure#9}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}(), ManagerLevel, {closure#2}(), ProDataImporter (+16 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.11
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 128 - "UserRepository"
Cohesion: 0.08
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 133 - ".time"
Cohesion: 0.07
Nodes (9): {closure#14}(), {closure#1}(), Submissions, Distance, Deduplicator, Facts, BudgetExceeded, Text (+1 more)

### Community 134 - ".sendToGroup"
Cohesion: 0.18
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 136 - "DataValidator"
Cohesion: 0.11
Nodes (3): DataValidator, PlayerMatcher, Text

### Community 138 - "2. Rozhodnutí (ADR)"
Cohesion: 0.08
Nodes (24): Schemas, 10. Provoz, 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 6. Fáze 0 – Data Feasibility (výsledek), 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky (+16 more)

### Community 139 - "e"
Cohesion: 0.10
Nodes (18): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_ago() (+10 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.12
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

### Community 151 - "CareerQueries.php"
Cohesion: 0.12
Nodes (5): {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 153 - ".comment"
Cohesion: 0.10
Nodes (14): {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}(), {closure#32}(), {closure#8}(), uuid(), {closure#106}() (+6 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 163 - ".get"
Cohesion: 0.12
Nodes (5): PhotoType, PollType, TextType, {closure#5}(), {closure#48}()

### Community 234 - "CheckoutCoach"
Cohesion: 0.10
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 235 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 238 - "Claims"
Cohesion: 0.21
Nodes (6): {closure#28}(), ForbiddenException, Claims, {closure#14}(), {closure#15}(), {closure#17}()

### Community 242 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.17
Nodes (10): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze (+2 more)

### Community 269 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

## Knowledge Gaps
- **156 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `social/run.php`, `OnlineMatchRepository`, `.requireUser`, `.fetchAll`, `NewsArticleWriter.php`, `TournamentEngine`, `PdcDataImporter.php`, `messages.php`, `.social`, `SocialPush`, `BlockService`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `.transaction`, `MatchEngine`, `safety/run.php`, `CareerQueries.php`, `DuelService`, `engagement.php`, `MatchRepository`, `BattleService`, `SocialPeople`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `SafetyShield`, `.fetchAll`, `PushService`, `engine`, `.fetchAll`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `InvalidArgumentException`, `App\Safety\SafetyShield`, `SafetyException`, `NewsArticleWriter`, `App\Core\Database`, `FriendDossier`, `PlayerXp`, `SocialService`, `GroupService`, `SocialMediaStorage`, `FriendDossier.php`, `SocialOpponents`, `App\Social\SocialPeople`, `OpenAiModeration`, `PlayerProfileFactory`, `PostAdapter.php`, `1. Výchozí stav projektu (analýza)`, `CareerDiagnostics`, `.fetch`, `MomentRepository`, `TrustCenter.php`?**
  _High betweenness centrality (0.177) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `Application`, `.requireUser`, `.json`, `.fetchAll`, `.input`, `Router`, `.all`, `SocialController.php`, `PdcDataImporter`, `FriendRepository`, `PageController`, `safety/run.php`, `SafetyAdminController`, `MatchRepository`, `MomentRepository`, `TrustCenter`?**
  _High betweenness centrality (0.050) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.025806451612903226 - nodes in this community are weakly interconnected._
- **Why does `e()` connect `e` to `ui.php`, `Application`, `app-career.php`, `public/dashboard.php`, `career/_helpers.php`, `app-nav.php`, `e`, `admin/tournament.php`, `app-statistics.php`, `safety/settings.php`, `SafetyAdminController`, `keywords.php`?**
  _High betweenness centrality (0.050) - this node is a cross-community bridge._