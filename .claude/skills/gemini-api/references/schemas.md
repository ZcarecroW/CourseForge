# Gemini REST schemas - v1beta discovery document, revision 20261126

Generated on 2026-11-30 from
`https://generativelanguage.googleapis.com/$discovery/rest?version=v1beta`
(public, no key needed). Field names are the JSON (camelCase) names; type,
"output only" and enum values are as the document states them. This is the
authoritative list of what a request may contain: any other top-level key in
a GenerateContentRequest is a 400.

Things worth knowing that are easy to miss in the lists below:

- `GenerateContentRequest.store` and `.continuationToken` are top-level.
- `GenerationConfig.temperature`, `topP` and `topK` are still in the schema;
  the description says they are "no longer supported and silently ignored on
  Gemini 3.6 Flash and newer models".
- `ThinkingConfig.thinkingLevel` includes `XHIGH` (Neon, Hydrogen only) and
  `MINIMAL` (not on Gemini 4 or 3.8 Flash); "use with earlier models results
  in an error".
- `Candidate.finishReason` includes `CONTINUATION`; `Candidate` has
  `continuationToken` and `finishMessage`.
- `ModelStatus.modelStage` includes `LEGACY`, `DEPRECATED` and `RETIRED`.
- `BatchStats` counters are strings (int64).
- `GenerateContentBatch.state` uses the `BATCH_STATE_` prefix while the batch
  guide prints `JOB_STATE_`.
- `GenerateContentBatch.priority` exists (higher runs first, default 0) and
  `output` mirrors the Operation's response.

To regenerate, see SKILL.md section 17.

### GenerateContentRequest

- `tools` (array<Tool>)
- `cachedContent` (string)
- `generationConfig` (GenerationConfig)
- `toolConfig` (ToolConfig)
- `contents` (array<Content>)
- `safetySettings` (array<SafetySetting>)
- `systemInstruction` (Content)
- `continuationToken` (string)
- `model` (string)
- `serviceTier` (string): unspecified, standard, flex, priority
- `store` (boolean)
- `labels` (object)

### GenerationConfig

- `audioTranscriptionConfig` (AudioTranscriptionConfig)
- `thinkingConfig` (ThinkingConfig)
- `responseFormat` (ResponseFormatConfig)
- `_responseJsonSchema` (any, DEPRECATED)
- `responseLogprobs` (boolean)
- `mediaResolution` (string): MEDIA_RESOLUTION_UNSPECIFIED, MEDIA_RESOLUTION_LOW, MEDIA_RESOLUTION_MEDIUM, MEDIA_RESOLUTION_HIGH
- `logprobs` (integer)
- `maxOutputTokens` (integer)
- `enableAffectiveDialog` (boolean)
- `candidateCount` (integer)
- `topK` (integer)
- `frequencyPenalty` (number)
- `presencePenalty` (number)
- `topP` (number)
- `responseSchema` (Schema, DEPRECATED)
- `temperature` (number)
- `enableEnhancedCivicAnswers` (boolean)
- `responseMimeType` (string)
- `translationConfig` (TranslationConfig)
- `speechConfig` (SpeechConfig)
- `responseModalities` (array<string>)
- `seed` (integer)
- `stopSequences` (array<string>)
- `imageConfig` (ImageConfig)
- `responseJsonSchema` (any)

### ThinkingConfig

- `thinkingBudget` (integer)
- `thinkingLevel` (string): THINKING_LEVEL_UNSPECIFIED, MINIMAL, LOW, MEDIUM, HIGH, XHIGH
- `includeThoughts` (boolean)

### Content

- `parts` (array<Part>)
- `role` (string)

### Part

- `fileData` (FileData)
- `text` (string)
- `partMetadata` (object)
- `executableCode` (ExecutableCode)
- `audioMetadata` (AudioMetadata)
- `thought` (boolean)
- `functionCall` (FunctionCall)
- `toolCall` (ToolCall)
- `audioTranscription` (AudioTranscription)
- `functionResponse` (FunctionResponse)
- `videoMetadata` (VideoMetadata)
- `codeExecutionResult` (CodeExecutionResult)
- `toolResponse` (ToolResponse)
- `spreadsheetMetadata` (SpreadsheetMetadata)
- `documentMetadata` (DocumentMetadata)
- `mediaResolution` (V1mainMediaResolution)
- `thoughtSignature` (string)
- `speechMetadata` (SpeechMetadata)
- `inlineData` (Blob)
- `mediaProcessing` (string): MEDIA_PROCESSING_UNSPECIFIED, STATIC, AGENTIC

### Tool

- `googleSearch` (GoogleSearch)
- `mcpServers` (array<McpServer>)
- `googleSearchRetrieval` (GoogleSearchRetrieval)
- `urlContext` (UrlContext)
- `computerUse` (ComputerUse)
- `functionDeclarations` (array<FunctionDeclaration>)
- `fileSearch` (FileSearch)
- `googleMaps` (GoogleMaps)
- `codeExecution` (CodeExecution)

### GoogleSearch

- `timeRangeFilter` (Interval)
- `searchTypes` (SearchTypes)

### SafetySetting

- `threshold` (string): HARM_BLOCK_THRESHOLD_UNSPECIFIED, BLOCK_LOW_AND_ABOVE, BLOCK_MEDIUM_AND_ABOVE, BLOCK_ONLY_HIGH, BLOCK_NONE, OFF
- `category` (string): HARM_CATEGORY_UNSPECIFIED, HARM_CATEGORY_DEROGATORY, HARM_CATEGORY_TOXICITY, HARM_CATEGORY_VIOLENCE, HARM_CATEGORY_SEXUAL, HARM_CATEGORY_MEDICAL, HARM_CATEGORY_DANGEROUS, HARM_CATEGORY_HARASSMENT, HARM_CATEGORY_HATE_SPEECH, HARM_CATEGORY_SEXUALLY_EXPLICIT, HARM_CATEGORY_DANGEROUS_CONTENT, HARM_CATEGORY_CIVIC_INTEGRITY, HARM_CATEGORY_JAILBREAK

### GenerateContentResponse

- `promptFeedback` (PromptFeedback)
- `modelStatus` (ModelStatus, output only)
- `responseId` (string, output only)
- `modelVersion` (string, output only)
- `candidates` (array<Candidate>)
- `usageMetadata` (UsageMetadata, output only)

### Candidate

- `content` (Content, output only)
- `continuationToken` (string)
- `safetyRatings` (array<SafetyRating>)
- `logprobsResult` (LogprobsResult, output only)
- `tokenCount` (integer, output only)
- `finishMessage` (string, output only)
- `finishReason` (string, output only): FINISH_REASON_UNSPECIFIED, STOP, MAX_TOKENS, SAFETY, RECITATION, LANGUAGE, OTHER, BLOCKLIST, PROHIBITED_CONTENT, SPII, MALFORMED_FUNCTION_CALL, IMAGE_SAFETY, IMAGE_PROHIBITED_CONTENT, IMAGE_OTHER, NO_IMAGE, IMAGE_RECITATION, UNEXPECTED_TOOL_CALL, TOO_MANY_TOOL_CALLS, MISSING_THOUGHT_SIGNATURE, MALFORMED_RESPONSE, ESCALATION, PUP_LIMITED_DISABLED, CONTINUATION
- `citationMetadata` (CitationMetadata, output only)
- `urlContextMetadata` (UrlContextMetadata, output only)
- `index` (integer, output only)
- `groundingAttributions` (array<GroundingAttribution>, output only)
- `avgLogprobs` (number, output only)
- `groundingMetadata` (GroundingMetadata, output only)

### UsageMetadata

- `promptTokensDetails` (array<ModalityTokenCount>, output only)
- `candidatesTokenCount` (integer)
- `totalTokenCount` (integer)
- `toolUsePromptTokenCount` (integer, output only)
- `promptTokenCount` (integer)
- `toolUsePromptTokensDetails` (array<ModalityTokenCount>, output only)
- `cachedContentTokenCount` (integer)
- `cacheTokensDetails` (array<ModalityTokenCount>, output only)
- `thoughtsTokenCount` (integer, output only)
- `serviceTier` (string, output only): unspecified, standard, flex, priority
- `candidatesTokensDetails` (array<ModalityTokenCount>, output only)

### PromptFeedback

- `safetyRatings` (array<SafetyRating>)
- `blockReason` (string): BLOCK_REASON_UNSPECIFIED, SAFETY, OTHER, BLOCKLIST, PROHIBITED_CONTENT, IMAGE_SAFETY

### ModelStatus

- `modelStage` (string): MODEL_STAGE_UNSPECIFIED, UNSTABLE_EXPERIMENTAL, EXPERIMENTAL, PREVIEW, STABLE, LEGACY, DEPRECATED, RETIRED
- `message` (string)
- `retirementTime` (string)

### GroundingMetadata

- `googleMapsWidgetContextToken` (string)
- `groundingSupports` (array<GoogleAiGenerativelanguageV1betaGroundingSupport>)
- `retrievalMetadata` (RetrievalMetadata)
- `imageSearchQueries` (array<string>)
- `searchEntryPoint` (SearchEntryPoint)
- `webSearchQueries` (array<string>)
- `groundingChunks` (array<GroundingChunk>)

### GroundingChunk

- `retrievedContext` (RetrievedContext)
- `maps` (Maps)
- `web` (Web)
- `image` (Image)

### GroundingSupport

(not in this revision)

### SearchEntryPoint

- `renderedContent` (string)
- `sdkBlob` (string)

### Model

- `inputTokenLimit` (integer)
- `supportedGenerationMethods` (array<string>)
- `temperature` (number)
- `thinking` (boolean)
- `displayName` (string)
- `baseModelId` (string)
- `topP` (number)
- `outputTokenLimit` (integer)
- `maxTemperature` (number)
- `description` (string)
- `version` (string)
- `topK` (integer)
- `name` (string)

### ListModelsResponse

- `models` (array<Model>)
- `nextPageToken` (string)

### GenerateContentBatch

- `displayName` (string)
- `updateTime` (string, output only)
- `output` (GenerateContentBatchOutput, output only)
- `state` (string, output only): BATCH_STATE_UNSPECIFIED, BATCH_STATE_PENDING, BATCH_STATE_RUNNING, BATCH_STATE_SUCCEEDED, BATCH_STATE_FAILED, BATCH_STATE_CANCELLED, BATCH_STATE_EXPIRED
- `createTime` (string, output only)
- `endTime` (string, output only)
- `model` (string)
- `inputConfig` (InputConfig)
- `name` (string, output only)
- `batchStats` (BatchStats, output only)
- `priority` (string, int64 as string)

### BatchStats

- `failedRequestCount` (string, output only, int64 as string)
- `requestCount` (string, output only, int64 as string)
- `successfulRequestCount` (string, output only, int64 as string)
- `pendingRequestCount` (string, output only, int64 as string)

### InputConfig

- `requests` (InlinedRequests)
- `fileName` (string)

### InlinedRequests

- `requests` (array<InlinedRequest>)

### InlinedRequest

- `request` (GenerateContentRequest)
- `metadata` (object)

### InlinedResponses

- `inlinedResponses` (array<InlinedResponse>, output only)

### InlinedResponse

- `error` (Status, output only)
- `response` (GenerateContentResponse, output only)
- `metadata` (object, output only)

### GenerateContentBatchOutput

- `responsesFile` (string, output only)
- `inlinedResponses` (InlinedResponses, output only)

### Operation

- `error` (Status)
- `name` (string)
- `metadata` (object)
- `response` (object)
- `done` (boolean)

### Status

- `code` (integer)
- `message` (string)
- `details` (array<object>)

### CachedContent

- `updateTime` (string, output only)
- `systemInstruction` (Content)
- `toolConfig` (ToolConfig)
- `tools` (array<Tool>)
- `createTime` (string, output only)
- `name` (string, output only)
- `ttl` (string)
- `displayName` (string)
- `contents` (array<Content>)
- `expireTime` (string)
- `model` (string)
- `usageMetadata` (CachedContentUsageMetadata, output only)
