<?php
/**
 * All bilingual UI strings for the M-CARE rule-based chat engine.
 * Edit strings here only — no other file contains hardcoded reply text.
 */
function mcare_chat_strings(string $lang): array
{
    $rw = $lang === 'rw';
    return [
        'greeting'               => $rw ? 'Muraho! Ni iki wifuza kumbaza?' : 'Hello! What would you like to ask?',
        'name_intro'             => $rw ? 'Murakaza neza! Ni iki wifuza kumbaza ku buzima bwawe?' : 'Nice to meet you! What would you like to know about your health?',
        'thanks'                 => $rw ? 'Murakaza neza. Niba hari ikindi kibahangayikishije, mwambwira.' : "You're welcome. If something else is concerning you, tell me.",
        'human_handoff'          => $rw ? 'Yego, ushobora kuvugana n\'umukozi w\'ubuzima. Koresha buto ya "Chat with your care team" kugira ngo utangire ikiganiro.' : 'Yes, you can talk with a care-team professional. Use the "Chat with your care team" button to open live chat.',
        'support_and_clarify'    => $rw ? 'Mbabarira kumva ko mutameze neza. Ni ibihe bimenyetso mufite? Mbwira uko umerewe neza kugira ngo nkufashe neza.' : "I'm sorry you're not feeling well. Can you describe your symptoms in more detail so I can help you better?",
        // %s = symptom label
        'sorry_symptom'          => $rw ? 'Mbabarira ko muribwa %s.' : "I'm sorry you're experiencing %s.",
        'sorry_symptom_correct'  => $rw ? 'Mbabarira, ubu ndabyumvise: muribwa %s.' : "I'm sorry — I understand now that you have %s.",
        'worsening_update'       => $rw ? 'Numvise ko %s birushijeho gukomera. Mbabarira. Nyamuneka vugana n\'umukozi w\'ubuzima vuba kugira ngo agusuzume.' : "I understand your %s is getting worse. I'm sorry. Please contact a health professional promptly for assessment.",
        'worsening_noted'        => $rw ? "Mbabarira ko birushijeho gukomera. Ibyo ndabyanditse. Nyamuneka vugana n'umukozi w'ubuzima vuba kugira ngo agufashe gusuzumwa." : "I'm sorry it has become worse. I've noted that. Please contact a health professional promptly for assessment.",
        // %s = negation label
        'negation_ack'           => $rw ? 'Murakoze kubisobanura. Numvise ko mutarwaye %s.' : 'Thanks for clarifying. I understand you do not have %s.',
        // %s = time reference
        'onset_ack'              => $rw ? 'Murakoze, numvise ko byatangiye %s.' : 'Thanks, I understand it started %s.',
        'severity_ack'           => $rw ? 'Murakoze kubisobanura.' : 'Thanks for clarifying.',
        'context_ack_pregnant'   => $rw ? 'Murakoze kumenyesha ko mutwite.' : 'Thanks for telling me.',
        'context_ack_postpartum' => $rw ? 'Murakoze kumenyesha ko mwabyaye vuba.' : 'Thanks for telling me.',
        // follow-up questions
        'q_pregnancy_status'     => $rw ? 'Ese muratwite ubu cyangwa mwarabyaye vuba?' : 'Are you currently pregnant or have you given birth recently?',
        'q_onset'                => $rw ? 'Byatangiye ryari?' : 'When did it start?',
        'q_visual_changes'       => $rw ? 'Ese mubona ibihu cyangwa mwabona nabi?' : 'Have you noticed blurred vision or other changes in your vision?',
        'q_severity'             => $rw ? 'Ububabare burakaze, buri hagati cyangwa buroroheje?' : 'Would you describe the pain as severe, moderate, or mild?',
        'q_human_review'         => $rw ? "Murakoze kubinsobanurira. Niba bikomeje cyangwa bikabije, vugana n'umukozi w'ubuzima kugira ngo agusuzume." : 'Thank you for explaining. If it continues or becomes severe, contact a health professional for an assessment.',
        'q_visual_urgent'        => $rw ? 'Ese mubona ibihu cyangwa mwabona nabi?' : 'Are you having blurred vision or other changes in your vision?',
        'q_abdominal_urgent'     => $rw ? "Ese mufite n'ububabare bukabije mu nda?" : 'Do you also have severe abdominal pain?',
        'q_fever_onset'          => $rw ? 'Umuriro watangiye ryari?' : 'When did the fever start?',
        'q_other_symptoms'       => $rw ? 'Ese hari ibindi bimenyetso mufite?' : 'Are you having any other symptoms?',
        // urgent messages
        'urgent_fever'           => $rw ? "Mbabarira, numvise ko mufite umuriro. Umuriro igihe utwite cyangwa umaze kubyara ugomba kwitabwaho n'umukozi w'ubuzima vuba. Mujye ku kigo nderabuzima ubu kugira ngo basuzume uko mumeze." : "I'm sorry you are feeling unwell. Fever during pregnancy or after birth should be assessed promptly by a health professional. Please go to a health facility now.",
        'urgent_headache'        => $rw ? "Mbabarira, numvise ko muribwa umutwe cyane. Umutwe ukabije igihe utwite cyangwa umaze kubyara ushobora gusaba ubuvuzi bwihuse. Mujye ku kigo nderabuzima ubu." : "I'm sorry you are experiencing a severe headache. It needs urgent medical assessment during pregnancy or after birth. Please go to a health facility now.",
        'urgent_general'         => $rw ? "Mbabarira, numvise ibimenyetso mwavuze. Bishobora gusaba ubuvuzi bwihuse. Mujye ku kigo nderabuzima cyangwa kwa muganga ubu, cyangwa mukoreshe inzira y'ubutabazi yo mu gace murimo." : "I'm sorry you are feeling unwell. These symptoms may need urgent medical assessment. Please go to a health facility now or use your local emergency pathway.",
        'urgent_notified'        => $rw ? " Itsinda ry'abaganga rikurikirana ubuzima bwawe ryamenyeshejwe kugira ngo risuzume ubutumwa." : ' Your care team has been notified to review this message.',
        'urgent_not_notified'    => $rw ? " Ntitwashoboye kumenyesha itsinda ry'ubuzima muri porogaramu; hamagara ikigo nderabuzima cyangwa ubutabazi bwo mu gace urimo." : ' The app could not notify your care team; contact your health facility or local emergency service now.',
        'urgent_no_diagnosis'    => $rw ? " Uyu mufasha ntasuzuma icyateye ibyo bimenyetso." : ' This helper cannot determine the cause of your symptoms.',
        'urgent_duplicate_head'  => $rw ? 'Ndabyumvise: umutwe uracyakubabaza cyane. Kubera ko wavuze ko ukomeye, jya ku kigo nderabuzima ubu kugira ngo bagusuzume.' : 'I understand: your severe headache is still bothering you. Please go to a health facility now for assessment.',
        'urgent_duplicate_gen'   => $rw ? 'Ndabyumvise: ibimenyetso wavuze biracyakubangamiye. Jya ku kigo nderabuzima ubu kugira ngo bagusuzume.' : 'I understand those symptoms are still concerning you. Please go to a health facility now for assessment.',
        'urgent_team_was_notified' => $rw ? " Itsinda ry'ubuzima ryari ryamenyeshejwe." : ' Your care team was already notified.',
        // help with context — %s = symptom label
        'help_urgent'            => $rw ? "Numvise ko ubaza icyo wakora. Kubera %s wavuze, jya ku kigo nderabuzima ubu kugira ngo bagusuzume; niba bishoboka, usabe umuntu uri hafi aguherekeze." : "I understand you're asking what to do about the %s you reported. Please go to a health facility now for assessment; if possible, ask someone nearby to accompany you.",
        'help_normal'            => $rw ? 'Numvise ko ubaza icyo wakora ku %s wavuze. Ushobora kwandikira itsinda ry\'ubuzima ukoresheje "Chat with your care team" kugira ngo rikugire inama zijyanye n\'uko umerewe.' : "I understand you're asking what to do about the %s you mentioned. Use \"Chat with your care team\" to get advice based on your situation.",
        'team_notified_suffix'   => $rw ? " Itsinda ry'ubuzima ryamenyeshejwe." : ' Your care team has been notified.',
        // maternal info
        'maternal_first'         => $rw ? 'Nshobora gufasha ku bibazo bijyanye no gutwita, imirire, kwiyitaho nyuma yo kubyara, cyangwa ibimenyetso. Ni ikibazo cyihariye wifuza kumenya?' : 'I can help with questions about pregnancy, nutrition, postpartum care, or symptoms. What specific question do you have?',
        'maternal_repeat'        => $rw ? 'Ushobora kumbaza nk\'izi ngero: "Ndagomba kurya iki igihe ntwite?" cyangwa "Ibimenyetso by\'ingorane ni ibihe?" Nzagerageza gushaka ibisubizo mu nyigisho zacu.' : 'You can ask things like: "What should I eat during pregnancy?" or "What are warning signs?" or "When should I go to the clinic?"',
        // catch-all
        'unrecognised'           => $rw ? 'Mbabarira, sinumvise neza. Ushobora kumbaza ku buzima bwawe, gutwita, imirire, ibimenyetso, cyangwa kwiyitaho nyuma yo kubyara. Gerageza gusobanura neza.' : "I'm not sure I understood that. You can ask me about your health, pregnancy, nutrition, symptoms, or postpartum care. Please try rephrasing.",
        // medicine safety
        'medicine_safety'        => $rw ? "Umutekano w'umuti uterwa n'ubwoko bwawo n'uko ubuzima bwawe buhagaze. Uyu mufasha ntashobora kukubwira umuti cyangwa igipimo cyo gufata. Baza umuganga, umubyaza cyangwa umufarumasiye mbere yo gufata, guhagarika cyangwa guhindura umuti. Niba wafashe umuti utari wo cyangwa ufite ingaruka zikomeye, hita ushaka ubuvuzi." : 'Medicine safety depends on the specific medicine and your circumstances. This helper cannot recommend a medicine or dose. Ask your clinician, midwife, or pharmacist before starting, stopping, or changing a medicine. If you took the wrong medicine or have a serious reaction, seek urgent care.',
        // error / system messages
        'error_question_length'  => $rw ? 'Andika ikibazo kigufi (inyuguti zitarenga 2,000).' : 'Enter a short question (up to 2,000 characters).',
        'error_unavailable'      => $rw ? "Ubufasha bwa AI ntibuboneka ubu. Ongera ugerageze nyuma cyangwa wandikire itsinda ry'ubuzima." : 'AI chat is unavailable right now. Please try again later or message your care team.',
        // duplicate urgent acknowledgements
        'repeat_urgent_head'     => $rw ? 'Ndabyumvise: umutwe uracyakubabaza cyane. Kubera ko wavuze ko ukomeye, jya ku kigo nderabuzima ubu kugira ngo bagusuzume.' : 'I understand: your severe headache is still bothering you. Please go to a health facility now for assessment.',
        'repeat_urgent_gen'      => $rw ? 'Ndabyumvise: ibimenyetso wavuze biracyakubangamiye. Jya ku kigo nderabuzima ubu kugira ngo bagusuzume.' : 'I understand those symptoms are still concerning you. Please go to a health facility now for assessment.',
        // symptom display labels
        'symptom_labels'         => $rw
            ? ['headache'=>'umutwe','abdominal_pain'=>'ububabare bwo mu nda','fever'=>'umuriro','nausea_vomiting'=>'isesemi cyangwa kuruka','tiredness'=>'umunaniro','breathing_difficulty'=>'guhumeka bigoranye','vision_changes'=>'kutabona neza','bleeding'=>'kuva amaraso']
            : ['headache'=>'headache','abdominal_pain'=>'abdominal pain','fever'=>'fever','nausea_vomiting'=>'nausea or vomiting','tiredness'=>'tiredness','breathing_difficulty'=>'difficulty breathing','vision_changes'=>'vision changes','bleeding'=>'bleeding'],
        // negation display labels
        'negation_labels'        => $rw
            ? ['vision_changes'=>'kutabona ibihu','headache'=>'kuribwa umutwe','fever'=>'kugira umuriro','abdominal_pain'=>'ububabare bwo mu nda']
            : ['vision_changes'=>'vision changes','headache'=>'headache','fever'=>'fever','abdominal_pain'=>'abdominal pain'],
    ];
}

/** Get one string, optionally sprintf-formatted. */
function mcare_s(string $key, string $lang, string ...$args): string
{
    $v = mcare_chat_strings($lang)[$key] ?? $key;
    return $args ? vsprintf($v, $args) : $v;
}

/** Get a symptom display label. */
function mcare_symptom_label(string $name, string $lang): string
{
    return mcare_chat_strings($lang)['symptom_labels'][$name] ?? $name;
}

/** Get a negation display label. */
function mcare_negation_label(string $name, string $lang): string
{
    return mcare_chat_strings($lang)['negation_labels'][$name] ?? $name;
}
