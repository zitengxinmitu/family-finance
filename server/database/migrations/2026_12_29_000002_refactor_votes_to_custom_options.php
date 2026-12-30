<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vote_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vote_id')->constrained('votes')->cascadeOnDelete();
            $table->string('label', 50);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['vote_id', 'sort_order']);
        });

        Schema::table('vote_ballots', function (Blueprint $table) {
            $table->unsignedBigInteger('option_id')->nullable()->after('user_id');
            $table->index('option_id');
            $table->foreign('option_id')->references('id')->on('vote_options')->cascadeOnDelete();
        });

        $now = now();
        $optionMap = [];

        DB::table('votes')
            ->select(['id', 'option_a_label', 'option_b_label'])
            ->orderBy('id')
            ->chunkById(200, function ($votes) use (&$optionMap, $now): void {
                foreach ($votes as $vote) {
                    $optionAId = DB::table('vote_options')->insertGetId([
                        'vote_id' => $vote->id,
                        'label' => $vote->option_a_label,
                        'sort_order' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $optionBId = DB::table('vote_options')->insertGetId([
                        'vote_id' => $vote->id,
                        'label' => $vote->option_b_label,
                        'sort_order' => 2,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $optionMap[(int) $vote->id] = [
                        'a' => $optionAId,
                        'b' => $optionBId,
                    ];
                }
            });

        DB::table('vote_ballots')
            ->select(['id', 'vote_id', 'choice'])
            ->orderBy('id')
            ->chunkById(200, function ($ballots) use ($optionMap): void {
                foreach ($ballots as $ballot) {
                    $optionId = $optionMap[(int) $ballot->vote_id][$ballot->choice] ?? null;
                    if ($optionId === null) {
                        continue;
                    }

                    DB::table('vote_ballots')
                        ->where('id', $ballot->id)
                        ->update(['option_id' => $optionId]);
                }
            });

        Schema::table('vote_ballots', function (Blueprint $table) {
            $table->unsignedBigInteger('option_id')->nullable(false)->change();
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->dropColumn(['option_a_label', 'option_b_label']);
        });

        Schema::table('vote_ballots', function (Blueprint $table) {
            $table->dropColumn('choice');
        });
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->string('option_a_label', 50)->nullable()->after('description');
            $table->string('option_b_label', 50)->nullable()->after('option_a_label');
        });

        Schema::table('vote_ballots', function (Blueprint $table) {
            $table->enum('choice', ['a', 'b'])->nullable()->after('user_id');
        });

        $optionsByVote = DB::table('vote_options')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('vote_id');

        $optionChoiceMap = [];
        foreach ($optionsByVote as $voteId => $options) {
            $ordered = $options->values();
            $first = $ordered->get(0);
            $second = $ordered->get(1);

            DB::table('votes')->where('id', $voteId)->update([
                'option_a_label' => $first->label ?? '',
                'option_b_label' => $second->label ?? ($first->label ?? ''),
            ]);

            foreach ($ordered as $index => $option) {
                $optionChoiceMap[(int) $option->id] = $index === 0 ? 'a' : 'b';
            }
        }

        DB::table('votes')
            ->select('id')
            ->orderBy('id')
            ->chunkById(200, function ($votes) use ($optionsByVote): void {
                foreach ($votes as $vote) {
                    if ($optionsByVote->has($vote->id)) {
                        continue;
                    }

                    DB::table('votes')->where('id', $vote->id)->update([
                        'option_a_label' => '',
                        'option_b_label' => '',
                    ]);
                }
            });

        DB::table('vote_ballots')
            ->select(['id', 'option_id'])
            ->orderBy('id')
            ->chunkById(200, function ($ballots) use ($optionChoiceMap): void {
                foreach ($ballots as $ballot) {
                    DB::table('vote_ballots')
                        ->where('id', $ballot->id)
                        ->update(['choice' => $optionChoiceMap[(int) $ballot->option_id] ?? 'a']);
                }
            });

        Schema::table('votes', function (Blueprint $table) {
            $table->string('option_a_label', 50)->nullable(false)->change();
            $table->string('option_b_label', 50)->nullable(false)->change();
        });

        Schema::table('vote_ballots', function (Blueprint $table) {
            $table->enum('choice', ['a', 'b'])->nullable(false)->change();
        });

        Schema::table('vote_ballots', function (Blueprint $table) {
            $table->dropForeign(['option_id']);
            $table->dropIndex(['option_id']);
            $table->dropColumn('option_id');
        });

        Schema::dropIfExists('vote_options');
    }
};
