# Bot list: sources, categories and status

The detector lives in `Oblique_Bot_Detector::get_bot_registry()`. Each entry is
`'lowercase-needle' => array( 'Label', 'category', 'status' )`. This file records **why** each
entry has its status. Last checked: **2026-11-30**.

## A match is a claim, not a verification

The plugin identifies bots by the `User-Agent` header, which **anyone can fake**. A row saying
"GPTBot" means *the request said it was GPTBot*. Verifying a bot needs a second signal:
- the provider's published IP ranges (OpenAI, Perplexity, Amazon, Anthropic's `/.well-known/sail`), or
- cryptographic **Web Bot Auth** signatures (Google-Agent, Exa, Parallel/ShapBot, Claude-Agent).

Neither is implemented yet; it's on the roadmap. Until then, the UI and readme must say
"identified by user agent", never "verified".

## Status

| Status | Meaning |
| --- | --- |
| **official** | The token is on the provider's own crawler documentation (sources below). |
| **legacy** | Formerly documented or widely used by the provider, no longer on its current page. Kept so old logs and old robots.txt rules still make sense. |
| **reported** | Not found on an official page; listed by the community-maintained [ai.robots.txt](https://github.com/ai-robots-txt/ai.robots.txt) (`robots.json`) with an operator. |
| **custom** | Added by a site through the `oblique_ai_scout_bot_list` filter. |

Tokens that are in **neither** an official page nor ai.robots.txt are not detected.

## Categories

| Key | Category | What it does |
| --- | --- | --- |
| `training` | AI training crawler | Collects content to train models |
| `search` | AI search crawler | Indexes content for AI search/answers |
| `user` | User-triggered fetcher | Fetches a page because a person asked an AI about it |
| `agent` | Browser agent | An AI agent browsing and acting on a user's behalf |
| `preview` | Social preview bot | Builds link previews when a URL is shared |
| `general` | General-purpose crawler | Broad crawling with several uses (datasets, ads, products) |

## Official sources

| Provider | Official tokens | Source |
| --- | --- | --- |
| OpenAI | GPTBot, OAI-SearchBot, ChatGPT-User, OAI-AdsBot | https://developers.openai.com/api/docs/bots |
| Anthropic | ClaudeBot, Claude-SearchBot, Claude-User | https://support.claude.com/en/articles/8896518 |
| Anthropic | Claude-Agent (hosted browsers; IPs at `claude.com/.well-known/sail`) | https://support.claude.com/en/articles/18234133 |
| Perplexity | PerplexityBot, Perplexity-User | https://docs.perplexity.ai/guides/bots |
| Google | Google-CloudVertexBot, Google-GeminiNotebook, Google-Agent; Google-NotebookLM = *former agent, supported until Aug 2026* (legacy) | https://developers.google.com/crawling/docs/crawlers-fetchers/google-user-triggered-fetchers and google-common-crawlers |
| Meta | meta-externalagent, meta-webindexer, meta-externalfetcher, meta-externalads, facebookexternalhit | https://developers.facebook.com/docs/sharing/webmasters/web-crawlers |
| Mistral | MistralAI-Training, MistralAI-Index, MistralAI-User | https://docs.mistral.ai/robots |
| Amazon | Amazonbot, Amzn-SearchBot, Amzn-User | https://developer.amazon.com/amazonbot |
| AWS | bedrockbot (customer-configured Bedrock web crawler) | https://docs.aws.amazon.com/bedrock/latest/userguide/webcrawl-data-source-connector.html |
| Common Crawl | CCBot | https://commoncrawl.org/ccbot |
| DuckDuckGo | DuckAssistBot | https://duckduckgo.com/duckduckgo-help-pages/results/duckassistbot |
| Ai2 | AI2Bot | https://allenai.org/crawler |
| Exa | ExaSearchBot, ExaUser | https://crawler.exa.ai/ |
| Parallel | ShapBot | https://docs.parallel.ai/resources/crawler.md |

### robots.txt-only control tokens

These are **never sent as a User-Agent**, so the detector does not look for them. They appear in
the robots.txt status list only (`Oblique_Robots_Checker`):

| Token | Source says |
| --- | --- |
| Google-Extended | "doesn't have a separate HTTP request user agent string" (Google common crawlers page) |
| Applebot-Extended | "does not crawl webpages" (https://support.apple.com/en-us/119829) |

## Removed before the first release (and why)

| Token | Reason |
| --- | --- |
| `chatgpt agent`, `chatgpt-browser` | Not on OpenAI's bots page (only GPTBot, OAI-SearchBot, ChatGPT-User, OAI-AdsBot) |
| `claude-code` | Not on Anthropic's crawler or hosted-browser pages |
| `mistral le chat` | Not on Mistral's page; Le Chat/Vibe fetches use MistralAI-User |
| `google-extended`, `applebot-extended` | robots.txt-only tokens (moved to the robots.txt checker) |
| `notebooklm` | Redundant; Google's tokens are Google-GeminiNotebook / Google-NotebookLM |
| `gemini-ai`, `bard-ai`, `xai-bot`, `cohere-command`, `huggingface-bot`, `character-ai`, `groq-bot`, `together-bot`, `replicate-bot`, `runpod-bot`, `proratainc` | Not on any official page and not in ai.robots.txt |
| `apis-google`, `linkedinbot` | Not AI bots (push notifications / link previews) and not verifiable here |

## Deliberately not detected

- **Search engines**: Googlebot, bingbot, Applebot, GoogleOther. Not AI-specific; they would flood
  the log. Sites can add them with the `oblique_ai_scout_bot_list` filter.
- **Generic words** (`code`, `cursor`, `spider`, `operator`, `nbot`, `dot`). Substring matching would
  flag normal browsers.

## Updating this list

1. Read the provider's official page; copy the token exactly.
2. Add it to the right group in `get_bot_registry()` with category and status; specific needles
   before shorter ones they contain.
3. Run the shadowing / false-positive checks (see development.md, "Adding a new bot").
4. Regenerate the tables below and update "Last checked".

## Full list by category

### AI training crawler (36)

| Bot | Matched token | Status |
| --- | --- | --- |
| GPTBot | `gptbot` | official |
| ClaudeBot | `claudebot` | official |
| Anthropic-AI | `anthropic-ai` | legacy |
| Meta-ExternalAgent | `meta-externalagent` | official |
| FacebookBot | `facebookbot` | legacy |
| MistralAI-Training | `mistralai-training` | official |
| Ai2Bot-Dolma | `ai2bot-dolma` | reported |
| AI2Bot | `ai2bot` | official |
| KimiBot | `kimibot` | reported |
| MoonshotBot | `moonshotbot` | reported |
| QwenBot | `qwenbot` | reported |
| ERNIEBot | `erniebot` | reported |
| Hunyuan | `hunyuan` | reported |
| YandexAdditional | `yandexadditional` | reported |
| YiBot | `yibot` | reported |
| DeepSeekBot | `deepseekbot` | reported |
| Bytespider | `bytespider` | reported |
| TikTokSpider | `tiktokspider` | reported |
| Timpibot | `timpibot` | reported |
| Cohere-Training-Data-Crawler | `cohere-training-data-crawler` | reported |
| Cohere-AI | `cohere-ai` | reported |
| PanguBot | `pangubot` | reported |
| BrightBot | `brightbot` | reported |
| Webzio-Extended | `webzio-extended` | reported |
| ImagesiftBot | `imagesiftbot` | reported |
| BigSur-AI | `bigsur.ai` | reported |
| ElevenlabsCrawler | `elevenlabscrawler` | reported |
| LAIONDownloader | `laiondownloader` | reported |
| img2dataset | `img2dataset` | reported |
| ICC-Crawler | `icc-crawler` | reported |
| FriendlyCrawler | `friendlycrawler` | reported |
| SBIntuitionsBot | `sbintuitionsbot` | reported |
| Cotoyogi | `cotoyogi` | reported |
| Reflectionbot | `reflectionbot` | reported |
| Factset_spyderbot | `factset_spyderbot` | reported |
| ISSCyberRiskCrawler | `isscyberriskcrawler` | reported |

### AI search crawler (29)

| Bot | Matched token | Status |
| --- | --- | --- |
| OAI-SearchBot | `oai-searchbot` | official |
| Claude-SearchBot | `claude-searchbot` | official |
| PerplexityBot | `perplexitybot` | official |
| Google-CloudVertexBot | `google-cloudvertexbot` | official |
| Meta-WebIndexer | `meta-webindexer` | official |
| MistralAI-Index | `mistralai-index` | official |
| Amzn-SearchBot | `amzn-searchbot` | official |
| bedrockbot | `bedrockbot` | official |
| Amazon-QBusiness | `amazon-qbusiness` | reported |
| Amazon-Kendra | `amazon-kendra` | reported |
| DuckAssistBot | `duckassistbot` | official |
| ExaSearchBot | `exasearchbot` | official |
| ExaBot | `exabot` | reported |
| ShapBot | `shapbot` | official |
| xAI-Grok | `xai-grok` | reported |
| GrokBot | `grokbot` | reported |
| Kimi-SearchBot | `kimi-searchbot` | reported |
| DoubaoBot | `doubaobot` | reported |
| YouBot | `youbot` | reported |
| Andibot | `andibot` | reported |
| TavilyBot | `tavilybot` | reported |
| Bravebot | `bravebot` | reported |
| LinkupBot | `linkupbot` | reported |
| KeenableBot | `keenablebot` | reported |
| iAskSpider | `iaskspider` | reported |
| iAskBot | `iaskbot` | reported |
| Cloudflare-AutoRAG | `cloudflare-autorag` | reported |
| AzureAI-SearchBot | `azureai-searchbot` | reported |
| Atlassian-Bot | `atlassian-bot` | reported |

### User-triggered fetcher (31)

| Bot | Matched token | Status |
| --- | --- | --- |
| ChatGPT-User | `chatgpt-user` | official |
| Claude-User | `claude-user` | official |
| Claude-Web | `claude-web` | legacy |
| Perplexity-User | `perplexity-user` | official |
| Google-GeminiNotebook | `google-gemininotebook` | official |
| Google-NotebookLM | `google-notebooklm` | legacy |
| GoogleAgent-URLContext | `googleagent-urlcontext` | reported |
| Gemini-Deep-Research | `gemini-deep-research` | reported |
| Google-Gemini-CLI | `google-gemini-cli` | reported |
| Google-Firebase | `google-firebase` | reported |
| Meta-ExternalFetcher | `meta-externalfetcher` | official |
| MistralAI-User | `mistralai-user` | official |
| Amzn-User | `amzn-user` | official |
| AI2Bot-DeepResearchEval | `ai2bot-deepresearcheval` | reported |
| ExaUser | `exauser` | official |
| Shap-User | `shap-user` | reported |
| GrokAppAndroid | `grokappandroid` | reported |
| Kimi-User | `kimi-user` | reported |
| TongyiBot | `tongyibot` | reported |
| YiyanBot | `yiyanbot` | reported |
| Diffbot-User | `diffbot-user` | reported |
| LinerBot | `linerbot` | reported |
| QualifiedBot | `qualifiedbot` | reported |
| PhindBot | `phindbot` | reported |
| Kagi-Fetcher | `kagi-fetcher` | reported |
| ElevenlabsBot | `elevenlabsbot` | reported |
| KlaviyoAIBot | `klaviyoaibot` | reported |
| ScryBot | `scrybot` | reported |
| SemrushBot-OCOB | `semrushbot-ocob` | reported |
| SemrushBot-SWA | `semrushbot-swa` | reported |
| QuillBot | `quillbot` | reported |

### Browser agent (9)

| Bot | Matched token | Status |
| --- | --- | --- |
| Claude-Agent | `claude-agent` | official |
| Google-Agent | `google-agent` | official |
| GoogleAgent-Mariner | `googleagent-mariner` | reported |
| NovaAct | `novaact` | reported |
| AmazonBuyForMe | `amazonbuyforme` | reported |
| Kimi-Agent | `kimi-agent` | reported |
| MiniMaxAgent | `minimaxagent` | reported |
| Devin | `devin` | reported |
| Manus-User | `manus-user` | reported |

### Social preview bot (1)

| Bot | Matched token | Status |
| --- | --- | --- |
| FacebookExternalHit | `facebookexternalhit` | official |

### General-purpose crawler (13)

| Bot | Matched token | Status |
| --- | --- | --- |
| OAI-AdsBot | `oai-adsbot` | official |
| Meta-ExternalAds | `meta-externalads` | official |
| Amazonbot | `amazonbot` | official |
| CCBot | `ccbot` | official |
| Omgilibot | `omgilibot` | reported |
| Omgili | `omgili` | reported |
| Diffbot | `diffbot` | reported |
| PetalBot | `petalbot` | reported |
| FirecrawlAgent | `firecrawlagent` | reported |
| VelenPublicWebCrawler | `velenpublicwebcrawler` | reported |
| Panscient | `panscient` | reported |
| Crawl4AI | `crawl4ai` | reported |
| EchoboxBot | `echoboxbot` | reported |
