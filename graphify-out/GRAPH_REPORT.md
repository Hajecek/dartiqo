# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 551 files · ~466,449 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6195 nodes · 17074 edges · 281 communities (132 shown, 149 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3363 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `18f567e4`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- OnlineMatchRepository
- .requireUser
- An
- CareerException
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
- CsoTerminovkaProvider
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
- n
- .time
- .get
- PlayerProfileFactory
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
- CardContext
- RadarAdmin
- Eo
- Auth
- AvatarAdapter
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
- Database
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
- .lobbyOpponent
- LiveMatchPayload
- MatchPayload
- groups.php
- App\Safety\SafetyShield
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
- PdcDataImporter
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- .query
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- WatchProvider
- UnconfiguredProProvider
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- .edit
- Submissions
- .sendToGroup
- DataValidator
- App\Controllers\Api\MatchController
- 2. Rozhodnutí (ADR)
- e
- 4. Moduly (`app/Career`)
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- .insert
- Obtížnost kariéry podle úrovně hráče
- .time
- OnlinePresence
- phoneUI
- app-statistics.php
- safety/settings.php
- CareerQueries.php
- .fetchAll
- career.js
- keywords.php
- e2e-api.php
- OpenAiResponsesClient
- applyHit
- career_db
- announce-local.sh
- board.js
- App\Controllers\Web\CareerController
- RuntimeException
- watch.php
- .show
- FantasyController
- StrikeService
- .validation
- InvalidArgumentException
- PresentContext
- TournamentEngine.php
- admin/tournament.php
- CareerEngine
- Router
- .canMessage
- TournamentCard
- ProDataImporter
- SocialOpponents
- TournamentAdminController
- SafetyController
- 1. Výchozí stav projektu (analýza)
- MessageAdapter
- AchievementType
- app
- Career Difficulty Scaling Implementation Plan
- SocialPostType
- 2. Rozhodnutí (ADR)
- ChallengeType
- PostType
- MomentType
- FindOpponentType
- ThisOrThatType
- PollType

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

## Communities (281 total, 149 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (112): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+104 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.08
Nodes (3): OnlineMatchRepository, {closure#2}(), MessageInvites

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (4): SocialController, SocialGroupsController, SocialMessagesController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "CareerException"
Cohesion: 0.08
Nodes (12): {closure#1}(), {closure#10}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), CalendarEngine, CareerStateReader (+4 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.09
Nodes (4): {closure#1}(), TournamentEngine, TournamentStages, {closure#3}()

### Community 7 - ".instance"
Cohesion: 0.12
Nodes (17): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), AccountActions (+9 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (49): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+41 more)

### Community 9 - ".all"
Cohesion: 0.17
Nodes (21): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+13 more)

### Community 10 - ".social"
Cohesion: 0.14
Nodes (8): {closure#6}(), {closure#7}(), KeywordRepository, SafetyMaintenance, {closure#54}(), {closure#55}(), {closure#56}(), {closure#57}()

### Community 11 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (20): SocialQuotaExceeded, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+12 more)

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
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.07
Nodes (6): FriendController, PeopleController, FriendController, TournamentPublicController, View, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.11
Nodes (12): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#17}(), {closure#18}(), {closure#19}() (+4 more)

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (8): {closure#10}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#48}()

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (10): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness (+2 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (27): check(), {closure#1}(), {closure#14}(), {closure#16}(), {closure#26}(), {closure#3}(), {closure#32}(), {closure#37}() (+19 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.04
Nodes (14): MessageReactions, {closure#7}(), {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}() (+6 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (20): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+12 more)

### Community 26 - "MatchRepository"
Cohesion: 0.13
Nodes (4): GameController, LiveController, MatchRepository, {closure#177}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "CsoTerminovkaProvider"
Cohesion: 0.06
Nodes (7): {closure#32}(), Finder, Distance, Deduplicator, CsoTerminovkaProvider, ListingProvider, Text

### Community 31 - "TrustCenter"
Cohesion: 0.15
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.10
Nodes (9): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, record_challenge_match(), {closure#188}(), {closure#189}() (+1 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): {closure#1}(), DecisionEngine, SafetySettings, {closure#1}(), Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.10
Nodes (10): {closure#4}(), {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+2 more)

### Community 36 - ".json"
Cohesion: 0.09
Nodes (11): ApiController, DeviceController, LiveMatchController, MatchController, OnlineMatchController, RankedController, {closure#1}(), {closure#2}() (+3 more)

### Community 37 - "ProviderUnavailable"
Cohesion: 0.03
Nodes (15): BudgetExceeded, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, ManualImportProvider, OpenAIWebSearchProvider, PosterVisionProvider (+7 more)

### Community 38 - ".input"
Cohesion: 0.12
Nodes (26): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+18 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.13
Nodes (5): ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, TournamentRepository

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (10): ContentAdapter, ReportService, ContentSnapshot, SafetyShield, {closure#27}(), {closure#28}(), {closure#29}(), {closure#36}() (+2 more)

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.11
Nodes (3): {closure#1}(), {closure#2}(), {closure#6}()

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

### Community 47 - ".time"
Cohesion: 0.10
Nodes (7): {closure#14}(), {closure#30}(), {closure#1}(), Notifier, Preferences, Facts, {closure#2}()

### Community 48 - ".get"
Cohesion: 0.07
Nodes (7): AbstractType, DuelType, MatchType, PhotoType, TextType, {closure#5}(), {closure#48}()

### Community 49 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (5): CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (13): Cache, DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, RSSImportProvider, SourceProvider (+5 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.07
Nodes (27): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#23}() (+19 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.14
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.09
Nodes (28): CareerMigrator, {closure#12}(), {closure#2}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}() (+20 more)

### Community 56 - "RankingEngine"
Cohesion: 0.10
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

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
Cohesion: 0.07
Nodes (17): {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#23}() (+9 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "SocialPayload"
Cohesion: 0.12
Nodes (3): SocialPayload, {closure#4}(), {closure#50}()

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.12
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (11): {closure#28}(), {closure#3}(), {closure#4}(), RadarAdmin, Claims, {closure#14}(), {closure#15}(), {closure#17}() (+3 more)

### Community 72 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 74 - "AvatarAdapter"
Cohesion: 0.05
Nodes (7): AvatarAdapter, BioAdapter, PostAdapter, ProfileAdapter, Quarantine, AvatarStorage, Co se kontroluje

### Community 75 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 76 - "SafetyException"
Cohesion: 0.16
Nodes (3): ForbiddenException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 78 - "TournamentHub"
Cohesion: 0.08
Nodes (4): Geocoder, JobRunner, Audit, TournamentHub

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.08
Nodes (44): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+36 more)

### Community 82 - "App\Core\Database"
Cohesion: 0.07
Nodes (16): ClubService, Ledger, Fantasy, {closure#1}(), PlayerMarket, CategoryEngine, SeasonService, Audit (+8 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "Database"
Cohesion: 0.07
Nodes (5): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository, ProfileNameAdapter

### Community 88 - "SocialService"
Cohesion: 0.07
Nodes (12): {closure#28}(), SocialService, {closure#35}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#179}() (+4 more)

### Community 90 - "SocialMediaStorage"
Cohesion: 0.07
Nodes (17): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, CreateContext, {closure#10}() (+9 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - "FriendDossier.php"
Cohesion: 0.12
Nodes (4): Clock, {closure#2}(), {closure#3}(), fresh_db()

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
Cohesion: 0.12
Nodes (3): {closure#33}(), {closure#40}(), {closure#42}()

### Community 100 - "same"
Cohesion: 0.10
Nodes (40): advanceUntilType(), {closure#1}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+32 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.05
Nodes (10): {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}(), MessageCards, {closure#1}(), {closure#1}(), db() (+2 more)

### Community 102 - ".lobbyOpponent"
Cohesion: 0.06
Nodes (27): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+19 more)

### Community 105 - "groups.php"
Cohesion: 0.04
Nodes (9): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#10}() (+1 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.05
Nodes (10): CommentAdapter, ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, RateLimiter, Testy (+2 more)

### Community 107 - ".all"
Cohesion: 0.10
Nodes (3): CareerController, PageController, Request

### Community 108 - "BattleView"
Cohesion: 0.12
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 110 - "App\Controllers\Api\SocialWatchController"
Cohesion: 0.39
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController

### Community 112 - "fantasy/run.php"
Cohesion: 0.08
Nodes (46): FixtureProvider, fantasy_db(), AssertionFailed, {closure#1}(), {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}() (+38 more)

### Community 115 - "FantasyController.php"
Cohesion: 0.07
Nodes (20): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#2}(), {closure#3}(), {closure#4}() (+12 more)

### Community 117 - "PdcDataImporter"
Cohesion: 0.11
Nodes (6): {closure#1}(), {closure#4}(), PdcDataImporter, {closure#58}(), {closure#59}(), {closure#60}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.07
Nodes (6): {closure#2}(), MessageRepository, SocialPush, {closure#15}(), {closure#59}(), {closure#72}()

### Community 121 - ".query"
Cohesion: 0.05
Nodes (18): StoryAdapter, BlockService, {closure#1}(), {closure#2}(), {closure#3}(), {closure#10}(), {closure#11}(), {closure#12}() (+10 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.12
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 125 - "App\Safety\Admin\TrustCenter"
Cohesion: 0.06
Nodes (5): {closure#5}(), {closure#6}(), {closure#7}(), {closure#1}(), ModerationState

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (5): AuthController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 133 - "Submissions"
Cohesion: 0.11
Nodes (5): {closure#22}(), RateLimitedException, Comments, Submissions, RateLimit

### Community 134 - ".sendToGroup"
Cohesion: 0.24
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 136 - "DataValidator"
Cohesion: 0.07
Nodes (5): DataProvider, DataValidator, {closure#1}(), FantasyDataCollector, PlayerMatcher

### Community 138 - "2. Rozhodnutí (ADR)"
Cohesion: 0.10
Nodes (19): 10. Provoz, 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa, ADR-F10: Server rozhoduje, klient zobrazuje (+11 more)

### Community 139 - "e"
Cohesion: 0.10
Nodes (18): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), tr_ago() (+10 more)

### Community 140 - "4. Moduly (`app/Career`)"
Cohesion: 0.11
Nodes (7): CareerChronicle, CareerRules, CareerWorld, FinanceEngine, SeasonCloser, WorldGenerator, 4. Moduly (`app/Career`)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 144 - ".insert"
Cohesion: 0.11
Nodes (8): {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#2}(), {closure#1}(), {closure#3}(), {closure#1}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - ".time"
Cohesion: 0.13
Nodes (3): {closure#1}(), RadarJobs, SourceCatalog

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 151 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 153 - ".fetchAll"
Cohesion: 0.07
Nodes (9): CareerPhotos, CareerQueries, {closure#7}(), {closure#5}(), {closure#3}(), SocialRepository, {closure#209}(), {closure#52}() (+1 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "OpenAiResponsesClient"
Cohesion: 0.11
Nodes (9): OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), ADR-F9: GPT jen sbírá data, nikdy nerozhoduje, {closure#60}(), {closure#61}(), {closure#62}() (+1 more)

### Community 163 - "career_db"
Cohesion: 0.15
Nodes (25): career_db(), {closure#10}(), {closure#28}(), {closure#29}(), {closure#38}(), {closure#44}(), {closure#45}(), {closure#55}() (+17 more)

### Community 171 - "App\Controllers\Web\CareerController"
Cohesion: 0.15
Nodes (6): CareerController, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#8}()

### Community 234 - "watch.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 235 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 239 - ".validation"
Cohesion: 0.13
Nodes (5): {closure#3}(), {closure#4}(), CareerInput, {closure#9}(), 6. Bezpečnost

### Community 241 - "PresentContext"
Cohesion: 0.12
Nodes (3): PresentContext, QuizType, VotingType

### Community 257 - "CareerEngine"
Cohesion: 0.16
Nodes (3): CareerEngine, CareerViews, {closure#18}()

### Community 259 - ".canMessage"
Cohesion: 0.13
Nodes (3): MessageRules, {closure#45}(), {closure#63}()

### Community 260 - "TournamentCard"
Cohesion: 0.15
Nodes (3): TournamentCard, TournamentType, TournamentShare

### Community 262 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 265 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.18
Nodes (9): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze, Kariéra (Dartiqo Career) (+1 more)

### Community 268 - "app"
Cohesion: 0.33
Nodes (7): app(), asset(), auth(), bot_photo(), load_env_file(), tournaments_db(), url()

### Community 269 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 271 - "2. Rozhodnutí (ADR)"
Cohesion: 0.22
Nodes (8): 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, ADR‑3: Migrace jen pro kariérní DB, ADR‑4: Virtuální čas, ADR‑5: Ukládání, souběh a idempotence, ADR‑6: Referenční data PDC vs. herní svět, ADR‑7: Normalizace oproti návrhu v zadání

## Knowledge Gaps
- **149 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `CareerEngine`, `OnlineMatchRepository`, `social/run.php`, `CareerException`, `TournamentEngine`, `Submissions`, `SocialOpponents`, `1. Výchozí stav projektu (analýza)`, `2. Rozhodnutí (ADR)`, `MessageAdapter`, `4. Moduly (`app/Career`)`, `.social`, `SocialMediaStorage`, `2. Rozhodnutí (ADR)`, `.insert`, `FriendRepository`, `MatchEngine`, `CareerQueries.php`, `DuelService`, `.fetchAll`, `MatchRepository`, `BattleService`, `engagement.php`, `SocialPeople`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `.json`, `SafetyShield`, `PlayerProfileFactory`, `PushService`, `engine`, `RankingEngine`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `AvatarAdapter`, `NewsArticleWriter`, `App\Core\Database`, `FriendDossier`, `PlayerXp`, `Closure`, `SocialMediaStorage`, `FriendDossier.php`, `.transaction`, `App\Social\SocialPeople`, `groups.php`, `App\Safety\SafetyShield`, `StrikeService`, `InvalidArgumentException`, `TournamentEngine.php`, `PdcDataImporter`, `4. Moduly (`app/Career`)`, `.query`, `MomentRepository`, `App\Safety\Admin\TrustCenter`?**
  _High betweenness centrality (0.208) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `UserRepository`, `CareerEngine`, `Application`, `.requireUser`, `.json`, `Router`, `.input`, `.instance`, `.all`, `App\Controllers\Web\CareerController`, `SafetyAdminController`, `SocialController.php`, `FriendRepository`, `PdcDataImporter`, `MatchRepository`, `MomentRepository`?**
  _High betweenness centrality (0.046) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02132335471608458 - nodes in this community are weakly interconnected._
- **Why does `e()` connect `e` to `ui.php`, `Application`, `app-career.php`, `public/dashboard.php`, `app`, `career/_helpers.php`, `app-nav.php`, `e`, `admin/tournament.php`, `app-statistics.php`, `safety/settings.php`, `keywords.php`?**
  _High betweenness centrality (0.041) - this node is a cross-community bridge._