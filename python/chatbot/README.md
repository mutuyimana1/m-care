# M-CARE dataset and RAG service

The chatbot has separate English, Kinyarwanda, and aligned parallel-data
pipelines. General-language records can support language search and evaluation;
they are never clinical answer evidence. Runtime maternal-health answers use
same-language knowledge records only when `approval_status=approved`, a role-2
healthcare professional reviewed them, their review metadata is complete, and
the review is current. The Python service re-ranks this approved context with
the configured multilingual embedding model before generation. If no approved
context is found, the configured model can still answer greetings and
non-clinical conversation. It must not guess at maternal-health facts without
relevant approved context. If generation is unavailable, the PHP chat endpoint
reports that AI chat is unavailable rather than selecting a canned answer.

## Dataset assessment as of 2026-12-05

| Dataset | Source / version | Format, language | License / access | Status and use |
|---|---|---|---|---|
| Kinyarwanda-English Parallel Corpus (Digital Umuganda) | [Hugging Face dataset](https://huggingface.co/datasets/DigitalUmuganda/kinyarwanda-english-machine-translation-dataset), commit `a69005be8d20e2982fedbe0474c5a653adf290f8` | TSV, `rw` + `en` | CC-BY-4.0; attribution retained | Downloaded: 47,824 rows. Validation and preprocessing both report 41,308 usable rows; 2,757 duplicates, 3,735 records with replacement characters, 10 empty, 10 language mismatches, 2 incomplete pairs, and 3 too-short rows. The pair sides are separate pipelines. This is general-domain translated text, not medically reviewed and never clinical answer evidence. |
| Mbaza Kinyarwanda monolingual | [Hugging Face dataset](https://huggingface.co/datasets/mbazaNLP/Kinyarwanda_monolingual_dataset) | Parquet, `rw` | License unverified | Not downloaded: Hugging Face returned HTTP 401. Requires an access grant and license review. |
| Mbaza Kinyarwanda education | [Hugging Face dataset](https://huggingface.co/datasets/mbazaNLP/kinyarwanda_education_corpus) | Parquet, `rw` | License unverified | Not downloaded: Hugging Face returned HTTP 401. Requires an access grant and license review. |
| Kinyarwanda FLEURS | [Mbaza NLP repository](https://huggingface.co/datasets/mbazaNLP/fleurs-kinyarwanda) | TSV transcript, `rw` | CC-BY-4.0 metadata; gated repository | Not downloaded: gated. Provide an authorized Hugging Face token and explicitly authorize this dataset ID on the server before retrying. The generic Google FLEURS card does not list Kinyarwanda; this registry uses the Kinyarwanda-specific repository. |
| Official Mozilla Common Voice Kinyarwanda | [Hugging Face Common Voice 17](https://huggingface.co/datasets/mozilla-foundation/common_voice_17_0) | Speech data | License/language subset not verified | Not downloaded. Confirm the subset and applicable Mozilla data-use terms first; no restricted data is fetched automatically. |
| Mbaza Common Voice text compilation | [Hugging Face dataset](https://huggingface.co/datasets/mbazaNLP/common-voice-kinyarwanda-english-dataset) | CSV text-only; `audio_filepath`, duration, one mixed text field | CC-BY-4.0 metadata | Not downloaded. The inspected file does not provide aligned, language-labelled sentences or audio, so it is not suitable for this import pipeline without upstream curation. |
| Malikeh medical QA candidate | [Hugging Face dataset](https://huggingface.co/datasets/Malikeh1375/medical-question-answering-datasets) | General medical QA | MIT metadata | Not downloaded. It is not pregnancy-specific, and sampled responses included unsourced advice. Excluded from clinical retrieval and automatic download. |
| Maternal health risk candidate | [Hugging Face dataset](https://huggingface.co/datasets/iamoluwafemi/maternal_health_risk_data_set) | Expected English classification data | License unverified | Not downloaded: Hugging Face returned HTTP 401. Requires access and license/quality verification. |
| WHO ANC reference excerpts | Bundled `datasets/who_anc_guidelines/data.json` | JSON, English | CC-BY-NC-SA-3.0-IGO | Present as reference excerpts only. They are marked `clinical_review_required`; they have not been approved and are not indexed for clinical answers. No Rwanda Ministry of Health source or professionally reviewed Kinyarwanda document was available to import during this implementation. |

The current download manifest is `datasets/manifest.json`. Dataset files are
ignored by Git and protected by the directory `.htaccess`; keep the data and
models on private storage in production. Set `MCARE_DATASETS_DIR` and
`MCARE_MODELS_DIR` to paths outside the PHP document root where possible. The
defaults are the requested `python/chatbot/datasets/` and
`python/chatbot/models/` directories, both denied by Apache configuration.

## Operations

Install the requirements in a private environment, set `MCARE_RAG_SERVICE_URL`
and `MCARE_RAG_TOKEN` in the PHP environment, and set `MCARE_RAG_TOKEN` in the
Python service environment. Then run the service bound to localhost:

```sh
python -m pip install -r python/chatbot/requirements.txt
cd python/chatbot
uvicorn rag_service:app --host 127.0.0.1 --port 8001
```

Set `MCARE_LLM_PROVIDER`, `MCARE_LLM_MODEL`, and the corresponding private
provider credential in the Python service environment for generated answers.
The existing PHP LLM configuration remains a fallback. Review provider privacy
and data-processing terms before sending any health content to a remote model.

Administrators can view status at `chatbot_datasets.php`. For offline
installation, use:

```sh
python python/chatbot/dataset_downloader.py --list
python python/chatbot/dataset_downloader.py
python python/chatbot/dataset_validator.py --id digital_umuganda_rw_en_parallel
```

Incremental downloads pin the Hugging Face commit SHA and skip a matching
revision. A gated dataset requires `HF_TOKEN` and its exact ID in
`MCARE_DATASET_AUTHORIZATIONS`; access is not inferred from a public card.
Validation reports malformed/empty rows, duplicates, language mismatches,
incomplete pairs, and invalid UTF-8 markers.

Run the dataset pipeline tests after installing the requirements:

```sh
cd python/chatbot
python -m unittest -v test_dataset_pipeline
```

The two RAG runtime tests are skipped if the service dependencies are not
installed; the dataset loader, validation, preprocessing, and downloader tests
remain runnable independently.

## Knowledge governance and models

Migration `030_maternal_knowledge_provenance.sql` adds the original source URL,
publication date, clinical topic, attribution, and reviewer role to
`tbl_ai_knowledge_documents`. The conversational PHP path supplies only
approved, same-language documents with complete provenance and an active
professional review to the private RAG service. Do not approve machine
translations as clinical content. Have a qualified maternal-health
professional author or review each Kinyarwanda version.

No conversational model has been fine-tuned, trained, or clinically evaluated
for this implementation. The configured sentence-transformer is a pretrained
embedding model and is not an M-CARE-trained model. Dataset validation is not
model evaluation. English and Kinyarwanda response evaluation still requires
separate, human-reviewed test sets and qualified reviewers.
