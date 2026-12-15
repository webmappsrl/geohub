<?php

use App\Console\Kernel;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * oc:9087: the scheduler passes --align-gallery to update_pois_from_osm only for the
 * clients whose setting is enabled.
 */
class ScheduleAlignGalleryTest extends TestCase
{
    private function updatePoisCommands(): array
    {
        $schedule = new Schedule;
        $method = new ReflectionMethod(Kernel::class, 'schedule');
        $method->setAccessible(true);
        $method->invoke($this->app->make(Kernel::class), $schedule);

        $commands = [];
        foreach ($schedule->events() as $event) {
            if (str_contains((string) $event->command, 'geohub:update_pois_from_osm')) {
                $commands[] = (string) $event->command;
            }
        }

        return $commands;
    }

    private function commandFor(array $commands, string $email): string
    {
        $matches = array_values(array_filter($commands, function ($command) use ($email) {
            return str_contains($command, $email);
        }));
        $this->assertCount(1, $matches, 'Expected exactly one update_pois_from_osm line for '.$email);

        return $matches[0];
    }

    public function test_schedule_lines_are_unchanged_when_settings_are_off()
    {
        config(['geohub.align_gallery_caiparma' => false, 'geohub.align_gallery_caipontedera' => false]);

        $commands = $this->updatePoisCommands();

        $this->assertStringEndsWith('geohub:update_pois_from_osm caiparma@webmapp.it', $this->commandFor($commands, 'caiparma@webmapp.it'));
        $this->assertStringEndsWith('geohub:update_pois_from_osm caipontedera@webmapp.it', $this->commandFor($commands, 'caipontedera@webmapp.it'));
    }

    public function test_schedule_passes_align_gallery_only_for_enabled_client()
    {
        config(['geohub.align_gallery_caiparma' => true, 'geohub.align_gallery_caipontedera' => false]);

        $commands = $this->updatePoisCommands();

        $this->assertStringEndsWith('caiparma@webmapp.it --align-gallery', $this->commandFor($commands, 'caiparma@webmapp.it'));
        $this->assertStringNotContainsString('--align-gallery', $this->commandFor($commands, 'caipontedera@webmapp.it'));
    }
}
