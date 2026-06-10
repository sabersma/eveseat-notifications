<?php

/*
 * This file is part of SeAT
 *
 * Copyright (C) 2015 to present Leon Jacobs
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, write to the Free Software Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301 USA.
 */

namespace Seat\Notifications\Commands;

use Illuminate\Console\Command;
use Seat\Eveapi\Jobs\Character\Notifications as NotificationsJob;
use Seat\Eveapi\Models\Character\CharacterAffiliation;
use Seat\Eveapi\Models\RefreshToken;
use Seat\Notifications\Models\NotificationGroup;

/**
 * Class EsiUpdateNotificationsFiltered.
 *
 * This command only syncs in-game notifications for characters that are
 * associated with at least one Notification Group via its affiliations.
 * Characters are resolved from group affiliations by:
 *   - type=char: the affiliation_id is directly a character_id
 *   - type=corp: all characters in that corporation (via CharacterAffiliation)
 *
 * @package Seat\Notifications\Commands
 */
class EsiUpdateNotificationsFiltered extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'esi:update:notifications:filtered {character_id? : Optional character_id to further filter}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Schedule updater job for character notifications, filtered by notification group affiliations';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // 1. Collect all unique character_ids from notification group affiliations
        $characterIds = $this->resolveCharacterIdsFromGroups();

        if ($characterIds->isEmpty()) {
            $this->info('No characters are associated with any notification group. Nothing to sync.');

            return $this::SUCCESS;
        }

        // 2. If an optional specific character_id is given, further filter
        $optionalId = $this->argument('character_id');

        // 3. Only process refresh tokens for resolved characters
        $processedCount = 0;

        RefreshToken::whereIn('character_id', $characterIds)
            ->when($optionalId, function ($query) use ($optionalId) {
                return $query->where('character_id', $optionalId);
            })
            ->each(function ($token) use (&$processedCount) {
                if (in_array((new NotificationsJob($token))->getScope(), $token->getScopes())) {
                    NotificationsJob::dispatch($token);
                    $processedCount++;
                }
            });

        $this->info(sprintf(
            'Processed %d refresh tokens for %d unique characters across notification groups.',
            $processedCount,
            $characterIds->count()
        ));

        return $this::SUCCESS;
    }

    /**
     * Resolve all unique character_ids that are associated with any notification group.
     *
     * Goes through every NotificationGroup's GroupAffiliations and:
     *   - For 'char' type: directly uses the affiliation_id as character_id
     *   - For 'corp' type: looks up all characters belonging to that corporation
     *
     * @return \Illuminate\Support\Collection
     */
    private function resolveCharacterIdsFromGroups()
    {
        $groups = NotificationGroup::with('affiliations')->get();

        $characterIds = collect();

        foreach ($groups as $group) {
            foreach ($group->affiliations as $affiliation) {
                if ($affiliation->type === 'char') {
                    $characterIds->push((int) $affiliation->affiliation_id);
                } elseif ($affiliation->type === 'corp') {
                    $corpCharacterIds = CharacterAffiliation::where('corporation_id', $affiliation->affiliation_id)
                        ->pluck('character_id');
                    $characterIds = $characterIds->merge($corpCharacterIds);
                }
            }
        }

        return $characterIds->unique()->values();
    }
}
