# M-CARE AI response and training workflow

## Integration plan and current design

The existing `mother_assistant.php` remains the single chatbot endpoint. It first applies deterministic emergency and medicine-safety checks. Simple greeting-only messages use the existing bilingual rule-based reply immediately instead of waiting for the configured response model; greetings that also include symptoms or another concern still follow normal safety and response handling. Other messages are sent to the configured response model, even when retrieval finds no approved document, so ordinary conversation and symptom follow-ups are generated dynamically rather than selected from canned answer pairs. The provider receives the current message, a short recent conversation window, structured symptom state, and any relevant same-language excerpts from approved knowledge documents. It does not receive names or maternal identifiers. Model responses are logged with a one-way prompt digest and source titles. For a health question without relevant approved evidence, the model is instructed not to guess and to direct the user to qualified staff. If recent urgent symptoms are in the conversation state, it should repeat the immediate-care guidance without delaying care. If generation is not configured or available, the endpoint reports that chat is unavailable rather than returning a scripted educational answer.

The training workflow is separate from chat inference. `ai_training.php` imports de-identified JSONL into the new database tables. Dataset examples start pending. A different nurse/health professional (role 2 or 4) must review each example and approve the dataset; an administrator can then queue a training job. `ai_service/train_intent.py` trains a character n-gram TF-IDF and logistic regression intent classifier, evaluates validation and held-out test splits including language-specific counts, stores evaluation results, and registers the artifact as a development model. This classifier does not generate medical advice and is not used for clinical triage.

## Configure dynamic response generation

Set these variables in the ignored project `.env` file for local XAMPP, or in the PHP/Apache process environment, then restart the web server. Use a valid provider, model name, and secret; the sample values in `.env.example` are placeholders. Never commit keys or expose them in `phpinfo()`.

```sh
MCARE_LLM_PROVIDER=openai
MCARE_LLM_API_KEY=your-secret-from-a-secret-store
MCARE_LLM_MODEL=your-approved-model-name
```

`MCARE_LLM_PROVIDER` supports `openai`, `anthropic`, `gemini`, and `ollama`. For OpenAI-compatible deployments, `MCARE_LLM_BASE_URL` can override the API base. For Ollama, set `MCARE_LLM_BASE_URL` to a private local endpoint (for example `http://127.0.0.1:11434`) and set the model name; no API key is required. The external provider will receive the mother’s message and recent conversation text when enabled. Review provider privacy, retention, data processing terms, and locally applicable approvals before enabling it. Emergency checks run before any provider request.

On `mother_chatbot.php`, type in the message box and press **Enter** or **Send message**; use **Shift+Enter** for a new line. The selected language follows the detected message language when it is clear, and otherwise uses the mother’s preferred language. The configured chat model is used for inference; the M-CARE dataset has not fine-tuned that model.

For the local Ollama configuration, install Ollama on the application machine, start its service, and download the exact model name configured in `.env` (for example, `ollama pull <model-name>`). Confirm `http://127.0.0.1:11434` is reachable from PHP/Apache. The chat page reports that AI is unavailable when the model service is stopped or no provider is configured; it does not substitute canned educational answers.

The Nutrition Content page uses the configured provider for **Translate with AI**. Set `MCARE_LLM_PROVIDER=gemini`, `MCARE_LLM_API_KEY`, and `MCARE_LLM_MODEL` in the ignored project `.env` file. Generated translations are saved as inactive drafts; staff should review them before publishing. No provider key is committed to this repository.

## Prepare and train an intent model

Install the worker dependencies in a private Python environment (Python 3.10+):

```sh
python3 -m venv ai_service/.venv
ai_service/.venv/bin/pip install -r ai_service/requirements.txt
```

The intent worker uses `scikit-learn` and `joblib` for training and artifacts,
and PyMySQL to connect to the same MySQL/MariaDB database as the PHP
application. These packages are listed in `ai_service/requirements.txt`; no
separate model download is needed. Keep this environment on the application
server and do not expose its model directory through the web server.

Upload UTF-8 JSONL through **AI datasets & training**. Each row must contain `text`, `language` (`en` or `rw`), `intent`, and a pseudonymous `source_group`. Rows sharing a source group are held in the same deterministic train/validation/test split. Do not use patient identifiers or unconsented chat content. The uploader must provide the authorization basis. Example:

```json
{"text":"Ndumva ndwaye","language":"rw","intent":"discomfort","source_group":"review-set-a-01"}
```

An independent clinical professional reviews every example and approves the dataset. An administrator queues `classifier_training`; run the worker on a private server:

```sh
MCARE_DATABASE_URL="mysql://USER:PASSWORD@HOST:3306/DBNAME" \
MCARE_MODEL_DIR=/var/lib/mcare/models \
ai_service/.venv/bin/python ai_service/train_intent.py --job-id 123
```

Use the same private `MCARE_DATABASE_URL` or discrete `MCARE_DB_HOST`,
`MCARE_DB_PORT`, `MCARE_DB_USER`, `MCARE_DB_PASSWORD`, and `MCARE_DB_NAME`
settings used by the PHP application. Store credentials in private server
configuration, never source control. `MCARE_MODEL_DIR` is required and must
point to a private directory outside the public web root.

The worker claims only a `queued` `classifier_training` job whose dataset is
approved. It trains only professionally approved examples with a valid
`annotations.intent`. At least 20 training examples, two labels with at least
two examples per label, and non-empty validation and test splits are required;
all three splits must include both `en` and `rw`, evaluation labels must occur
in training, and a source digest cannot cross splits. Invalid or insufficient
data marks the claimed job failed with an error in the existing job/log tables.
Validation and held-out test metrics are recorded alongside the model version
and artifact path. SIGINT/SIGTERM also marks a claimed job failed when the
database remains reachable. The model status is always `development`; the
worker never activates it or uses it for clinical decisions. The current
intent classifier is not connected to conversational generation or clinical
triage. A clinically validated, held-out dataset and formal deployment
approval are required before activation.

## Database

The fresh-install `mysql_schema.sql` includes the training tables. On an
existing database that does not yet have them, apply
`migrations/009_ai_training_workflow.sql` once before using dataset review or
training. The schema records dataset provenance and review decisions; it does
not populate examples or assert that training has happened.
