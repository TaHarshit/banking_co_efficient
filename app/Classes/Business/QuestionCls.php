<?php

namespace App\Classes\Business;

use App\Models\Question;
use App\Repositories\Business\QuestionRepository;
use Exception;
use Illuminate\Support\Facades\Session;

class QuestionCls
{
    protected $QuestionRep;

    public function __construct(QuestionRepository $QuestionRep)
    {
        $this->QuestionRep = $QuestionRep;
    }

    /**
     * Get all questions for a section
     */
    public function GetQuestionsBySection($sectionId, $businessId)
    {
        try {
            return $this->QuestionRep->GetQuestionsBySection($sectionId, $businessId);
        } catch (Exception $e) {
            return collect();
        }
    }

    /**
     * Get a single question by ID
     */
    public function GetQuestion($id, $businessId)
    {
        try {
            return $this->QuestionRep->GetQuestion($id, $businessId);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Get next order number
     */
    public function GetNextOrder($sectionId, $businessId)
    {
        try {
            return $this->QuestionRep->GetNextOrder($sectionId, $businessId);
        } catch (Exception $e) {
            return 1;
        }
    }

    /**
     * Store or update a question
     */
    public function StoreQuestion($request, $sectionId, $businessId, $id = 0)
    {
        try {
            $data = [
                'section_id' => $sectionId,
                'business_id' => $businessId,
                'question_type' => $request->question_type,
                'question_text_en' => $request->question_text_en,
                'question_text_fr' => $request->question_text_fr,
                'helper_text_en' => $request->helper_text_en,
                'helper_text_fr' => $request->helper_text_fr,
                'order' => $request->order ?? $this->GetNextOrder($sectionId, $businessId),
                'is_required' => $request->has('is_required') ? 1 : 0,
                'is_active' => $request->has('is_active') ? 1 : 0,
            ];

            $data['settings'] = $this->buildSettings($request);

            $question = $this->QuestionRep->StoreQuestion($data, $id);

            // Store options for select-type questions and rating scale
            if (in_array($request->question_type, [Question::TYPE_SINGLE_SELECT, Question::TYPE_MULTI_SELECT, Question::TYPE_RATING_SCALE])) {
                $options = $this->parseOptions($request);
                if (! empty($options)) {
                    $this->QuestionRep->StoreOptions($question->id, $options);
                }
            }

            $action = ($id > 0) ? 'Update Question' : 'Add Question';
            $desc = ($id > 0) ? "Updated question in section ID: {$sectionId}" : "Added new question in section ID: {$sectionId}";
            logBusinessActivity('Personalized Experience', $action, $question->id ?? $id, $desc, $data, $businessId);

            $message = ($id > 0)
                ? __('messages.question_updated')
                : __('messages.question_created');

            Session::flash('message', $message);
            Session::flash('icon', 'success');

            return redirect()->route('business.questions', $sectionId);

        } catch (Exception $e) {
            Session::flash('message', __('messages.something_went_wrong'));
            Session::flash('icon', 'danger');

            return redirect()->back()->withInput();
        }
    }

    /**
     * Build settings JSON based on question type
     */
    protected function buildSettings($request)
    {
        $settings = [];

        if ($request->question_type === Question::TYPE_MULTI_SELECT) {
            if ($request->filled('max_selections')) {
                $settings['max_selections'] = (int) $request->max_selections;
            }
        } elseif ($request->question_type === Question::TYPE_RATING_SCALE) {
            $settings['min_value'] = (int) ($request->min_value ?? 1);
            $settings['max_value'] = (int) ($request->max_value ?? 5);
        } elseif ($request->question_type === Question::TYPE_TEXT_INPUT) {
            if ($request->filled('min_characters')) {
                $settings['min_characters'] = (int) $request->min_characters;
            }
            if ($request->filled('max_characters')) {
                $settings['max_characters'] = (int) $request->max_characters;
            }
            if ($request->filled('placeholder_en')) {
                $settings['placeholder_en'] = $request->placeholder_en;
            }
            if ($request->filled('placeholder_fr')) {
                $settings['placeholder_fr'] = $request->placeholder_fr;
            }
        }

        return ! empty($settings) ? $settings : null;
    }

    /**
     * Parse options from request
     */
    private function parseOptions($request)
    {
        $options = [];

        // Support indexed options array: options[0][option_text_en]
        if ($request->has('options') && is_array($request->options)) {
            foreach ($request->options as $index => $opt) {
                if (! empty($opt['option_text_en']) || ! empty($opt['option_text_fr'])) {
                    $options[] = [
                        'text_en' => $opt['option_text_en'] ?? '',
                        'text_fr' => $opt['option_text_fr'] ?? ($opt['option_text_en'] ?? ''),
                        'subtitle_en' => $opt['option_subtitle_en'] ?? null,
                        'subtitle_fr' => $opt['option_subtitle_fr'] ?? null,
                    ];
                }
            }

            return $options;
        }

        $textsEn = $request->input('option_text_en', []);
        $textsFr = $request->input('option_text_fr', []);
        $subtitlesEn = $request->input('option_subtitle_en', []);
        $subtitlesFr = $request->input('option_subtitle_fr', []);

        foreach ($textsEn as $index => $textEn) {
            if (! empty($textEn)) {
                $options[] = [
                    'text_en' => $textEn,
                    'text_fr' => $textsFr[$index] ?? '',
                    'subtitle_en' => $subtitlesEn[$index] ?? null,
                    'subtitle_fr' => $subtitlesFr[$index] ?? null,
                ];
            }
        }

        return $options;
    }

    /**
     * Delete a question
     */
    public function DeleteQuestion($id, $businessId)
    {
        try {
            $question = $this->QuestionRep->GetQuestion($id, $businessId);
            $sectionId = $question ? $question->section_id : null;

            $this->QuestionRep->DeleteQuestion($id, $businessId);

            logBusinessActivity('Personalized Experience', 'Delete Question', $id, "Deleted question ID: {$id} from section ID: {$sectionId}", null, $businessId);

            Session::flash('message', __('messages.question_deleted'));
            Session::flash('icon', 'success');

            if ($sectionId) {
                return redirect()->route('business.questions', $sectionId);
            }

            return redirect()->route('business.sections');
        } catch (Exception $e) {
            Session::flash('message', __('messages.something_went_wrong'));
            Session::flash('icon', 'danger');

            return redirect()->route('business.sections');
        }
    }

    /**
     * Update question order
     */
    public function UpdateOrder($orderedIds, $businessId)
    {
        try {
            $res = $this->QuestionRep->UpdateOrder($orderedIds, $businessId);
            if ($res) {
                logBusinessActivity('Personalized Experience', 'Order Update', null, 'Updated order of questions', ['order' => $orderedIds], $businessId);
            }

            return $res;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Change question status
     */
    public function ChangeStatus($id, $status, $businessId)
    {
        try {
            $this->QuestionRep->ChangeStatus($id, $status, $businessId);
            $statusText = $status ? 'Active' : 'Inactive';
            logBusinessActivity('Personalized Experience', 'Status Change', $id, "Changed question status to: {$statusText}", ['status' => $status], $businessId);

            return 1;
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Get question type options
     */
    public function GetTypeOptions()
    {
        return Question::getTypeOptions();
    }

    /**
     * Export questions to CSV
     */
    public function ExportQuestions($sectionId, $businessId, $section)
    {
        try {
            $questions = $this->QuestionRep->GetQuestionsBySection($sectionId, $businessId);

            $filename = 'questions_'.str_replace(' ', '_', $section->title_en).'_'.date('Y-m-d_H-i-s').'.csv';

            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ];

            // Create CSV content
            $csvContent = "ID,Question Type,Question (EN),Question (FR),Helper Text (EN),Helper Text (FR),Order,Required,Status,Options\n";

            foreach ($questions as $question) {
                // Format options as: OptionEN|OptionFR|OptionEN|OptionFR...
                $optionsStr = '';
                if ($question->options && $question->options->count() > 0) {
                    $optionParts = [];
                    foreach ($question->options as $option) {
                        $optionParts[] = $option->text_en.'|'.$option->text_fr;
                    }
                    $optionsStr = implode('||', $optionParts);
                }

                $csvContent .= sprintf(
                    "%d,%s,\"%s\",\"%s\",\"%s\",\"%s\",%d,%s,%s,\"%s\"\n",
                    $question->id,
                    sanitizeSpreadsheetCell((string) $question->question_type),
                    str_replace('"', '""', (string) sanitizeSpreadsheetCell((string) $question->question_text_en)),
                    str_replace('"', '""', (string) sanitizeSpreadsheetCell((string) $question->question_text_fr)),
                    str_replace('"', '""', (string) sanitizeSpreadsheetCell((string) ($question->helper_text_en ?? ''))),
                    str_replace('"', '""', (string) sanitizeSpreadsheetCell((string) ($question->helper_text_fr ?? ''))),
                    $question->order,
                    $question->is_required ? 'Yes' : 'No',
                    $question->is_active ? 'Active' : 'Inactive',
                    str_replace('"', '""', (string) sanitizeSpreadsheetCell($optionsStr))
                );
            }

            return response()->make($csvContent, 200, $headers);
        } catch (Exception $e) {
            Session::flash('message', 'Export failed: '.$e->getMessage());
            Session::flash('icon', 'danger');

            return redirect()->back();
        }
    }

    /**
     * Import questions from CSV
     */
    public function ImportQuestions($request, $sectionId, $businessId)
    {
        try {
            $file = $request->file('file');
            $filePath = $file->getRealPath();

            $fileHandle = fopen($filePath, 'r');
            $header = fgetcsv($fileHandle);

            $importedCount = 0;
            $errors = [];

            while (($row = fgetcsv($fileHandle)) !== false) {
                try {
                    // Skip empty rows
                    if (empty($row[1]) || empty($row[2])) {
                        continue;
                    }

                    $data = [
                        'section_id' => $sectionId,
                        'business_id' => $businessId,
                        'question_type' => strtolower(trim($row[1] ?? 'single_select')),
                        'question_text_en' => trim($row[2] ?? ''),
                        'question_text_fr' => trim($row[3] ?? ''),
                        'helper_text_en' => trim($row[4] ?? ''),
                        'helper_text_fr' => trim($row[5] ?? ''),
                        'order' => intval($row[6] ?? ($importedCount + 1)),
                        'is_required' => strtolower(trim($row[7] ?? 'No')) === 'yes',
                        'is_active' => strtolower(trim($row[8] ?? 'Active')) === 'active',
                    ];

                    $question = $this->QuestionRep->StoreQuestion($data);

                    // Handle options if provided (column 9)
                    if (! empty($row[9]) && in_array($data['question_type'], ['single_select', 'multi_select'])) {
                        $optionsStr = trim($row[9]);
                        $optionPairs = explode('||', $optionsStr);
                        $options = [];

                        foreach ($optionPairs as $pair) {
                            $parts = explode('|', $pair);
                            $textEn = trim($parts[0] ?? '');
                            $textFr = trim($parts[1] ?? $textEn);

                            if (! empty($textEn)) {
                                $options[] = [
                                    'text_en' => $textEn,
                                    'text_fr' => $textFr,
                                ];
                            }
                        }

                        if (! empty($options)) {
                            $this->QuestionRep->StoreOptions($question->id, $options);
                        }
                    }

                    $importedCount++;
                } catch (Exception $e) {
                    $errors[] = 'Row '.($importedCount + 2).': '.$e->getMessage();
                }
            }

            fclose($fileHandle);

            if ($importedCount > 0) {
                logBusinessActivity('Personalized Experience', 'Import Questions', null, "Imported {$importedCount} questions for section ID: {$sectionId}", ['count' => $importedCount], $businessId);
                Session::flash('message', "Successfully imported {$importedCount} questions!");
                Session::flash('icon', 'success');
            }

            if (! empty($errors)) {
                Session::flash('warning', 'Some rows had errors: '.implode('; ', array_slice($errors, 0, 3)));
            }

            return redirect()->route('business.questions', $sectionId);
        } catch (Exception $e) {
            Session::flash('message', 'Import failed: '.$e->getMessage());
            Session::flash('icon', 'danger');

            return redirect()->back();
        }
    }

    /**
     * Download example CSV file
     */
    public function DownloadExample()
    {
        try {
            $filename = 'personalized_experience_questions_example.csv';

            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ];

            $csvContent = "ID,Question Type,Question (EN),Question (FR),Helper Text (EN),Helper Text (FR),Order,Required,Status,Options\n";
            $csvContent .= ',single_select,"What is your favorite genre?","Quel est votre genre préféré?","Select one","Sélectionnez un",1,Yes,Active,"Action|Action||Comedy|Comédie||Drama|Drame"'."\n";
            $csvContent .= ',multi_select,"Select your interests","Sélectionnez vos intérêts","Select all that apply","Sélectionnez tous les correspondants",2,Yes,Active,"Sports|Sports||Music|Musique||Movies|Films"'."\n";
            $csvContent .= ',rating_scale,"Rate your experience","Évaluez votre expérience","1-5 scale","Échelle 1-5",3,No,Active,'."\n";
            $csvContent .= ',text_input,"What is your name?","Quel est votre nom?","Enter your full name","Entrez votre nom complet",4,Yes,Active,'."\n";

            return response()->make($csvContent, 200, $headers);
        } catch (Exception $e) {
            Session::flash('message', 'Download failed: '.$e->getMessage());
            Session::flash('icon', 'danger');

            return redirect()->back();
        }
    }

    /**
     * Delete all questions in a section
     */
    public function DeleteAllQuestions($sectionId, $businessId)
    {
        try {
            $questions = $this->QuestionRep->GetQuestionsBySection($sectionId, $businessId);
            $deletedCount = 0;

            foreach ($questions as $question) {
                $this->QuestionRep->DeleteQuestion($question->id, $businessId);
                $deletedCount++;
            }

            logBusinessActivity('Personalized Experience', 'Delete All Questions', null, "Deleted all ({$deletedCount}) questions from section ID: {$sectionId}", null, $businessId);

            Session::flash('message', __('messages.all_questions_deleted'));
            Session::flash('icon', 'success');

            return redirect()->route('business.questions', $sectionId);

        } catch (Exception $e) {
            Session::flash('message', __('messages.something_went_wrong'));
            Session::flash('icon', 'danger');

            return redirect()->back();
        }
    }
}
