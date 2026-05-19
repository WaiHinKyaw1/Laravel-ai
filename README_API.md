# Frontend API Contract and Prompts

This document is for frontend integration with module-based endpoints:

- `download`
- `transcription` (alias: `transcript`)
- `translation` (alias: `translate`)
- `voice-over` (alias: `voiceover`, `voice_over`)

Base URL:

- `http://localhost:8000/api/frontend/modules`

---

## 1) Create Job (POST)

Endpoint:

- `POST /api/frontend/modules/{module}`

Example request:

```json
{
  "url": "https://example.com/video",
  "input_params": {
    "note": "optional metadata from frontend"
  }
}
```

Example response:

```json
{
  "status": "success",
  "module": "download",
  "asset_type": "download",
  "data": {
    "id": 12,
    "url": "https://example.com/video",
    "type": "DOWNLOAD",
    "status": "pending",
    "output_path": null,
    "assets": [],
    "created_at": "2026-04-22 10:10:10"
  }
}
```

---

## 2) List Jobs by Module (GET)

Endpoint:

- `GET /api/frontend/modules/{module}`

Example response:

```json
{
  "module": "translation",
  "asset_type": "translation",
  "data": [
    {
      "id": 10,
      "url": "https://example.com/video",
      "type": "TRANSLATION",
      "status": "completed",
      "output_path": "http://localhost:8000/storage/media/final_Job_10.mp4",
      "assets": [
        {
          "id": 41,
          "asset_type": "translation",
          "file_path": "media/Job_10_translation.txt",
          "file_url": "http://localhost:8000/storage/media/Job_10_translation.txt"
        }
      ],
      "created_at": "2026-04-22 10:11:20"
    }
  ]
}
```

---

## 3) Get One Job Result (GET)

Endpoint:

- `GET /api/frontend/modules/{module}/{id}`

Example response:

```json
{
  "module": "voice-over",
  "asset_type": "voice-over",
  "data": {
    "id": 15,
    "url": "https://example.com/video",
    "type": "VOICE-OVER",
    "status": "completed",
    "output_path": "http://localhost:8000/storage/media/final_Job_15.mp4",
    "assets": [
      {
        "id": 55,
        "asset_type": "voice-over",
        "file_path": "temp/Job_15_dubbed.mp3",
        "file_url": "http://localhost:8000/storage/temp/Job_15_dubbed.mp3"
      }
    ],
    "created_at": "2026-04-22 10:12:20"
  },
  "result": {
    "asset_type": "voice-over",
    "file_path": "temp/Job_15_dubbed.mp3",
    "file_url": "http://localhost:8000/storage/temp/Job_15_dubbed.mp3"
  }
}
```

---

## Asset Mapping by Frontend Feature

- `download` -> source video file (`.mp4`)
- `transcription` -> transcript file (`.txt`)
- `translation` -> translated text file (`.txt`)
- `voice-over` -> dubbed audio file (`.mp3`)

---

## Error Format

Unsupported module example:

```json
{
  "message": "Unsupported module.",
  "supported_modules": ["download", "transcription", "translation", "voice-over"]
}
```

---

## Frontend Integration Prompts (Copy/Paste)

Use these prompts with AI coding tools for your frontend project.

### Prompt 1: API Service Layer

Create a frontend API service in JavaScript/TypeScript for these endpoints:
- POST `/api/frontend/modules/{module}`
- GET `/api/frontend/modules/{module}`
- GET `/api/frontend/modules/{module}/{id}`

Requirements:
- Support modules: `download`, `transcription`, `translation`, `voice-over`
- Accept aliases: `transcript` => `transcription`, `translate` => `translation`, `voiceover`/`voice_over` => `voice-over`
- Typed request/response interfaces
- Centralized error handling
- Return normalized shape: `{ ok, data, error }`

### Prompt 2: Download Feature UI

Build a frontend page/component for `download` feature:
- Input field for video URL
- Submit button to create job with POST `/api/frontend/modules/download`
- Poll every 5 seconds with GET `/api/frontend/modules/download/{id}`
- When status becomes `completed`, show download button using `result.file_url`
- Show loading, error, and retry states

### Prompt 3: Transcription Feature UI

Build transcription UI:
- URL input + submit
- Create job using POST `/api/frontend/modules/transcription`
- Poll job detail endpoint
- On completed, fetch and display transcript text from `result.file_url`
- Add "Copy text" and "Download transcript" buttons

### Prompt 4: Translation Feature UI

Build translation UI:
- URL input + submit
- Create job with POST `/api/frontend/modules/translation`
- Poll GET detail endpoint
- On completed, read translated text from `result.file_url`
- Render readable text area and provide download button

### Prompt 5: Voice-over Feature UI

Build voice-over UI:
- URL input + submit
- Create job with POST `/api/frontend/modules/voice-over`
- Poll job detail endpoint
- On completed, render HTML audio player with `result.file_url`
- Add "Download audio" action

### Prompt 6: Shared Job Status Component

Create reusable job status component:
- Handles statuses: `pending`, `processing`, `downloading`, `extracting_audio`, `transcribing`, `translating`, `dubbing`, `merging`, `completed`, `fail`
- Show progress stepper/timeline
- Accept current status as prop
- Add friendly labels for each step

---

## Quick cURL Examples

Create download job:

```bash
curl -X POST http://localhost:8000/api/frontend/modules/download \
  -H "Content-Type: application/json" \
  -d "{\"url\":\"https://example.com/video\"}"
```

Get translation job detail:

```bash
curl http://localhost:8000/api/frontend/modules/translation/10
```

