<?php

declare(strict_types=1);

namespace App\Tools;

use AgentPHP\Tools\AbstractTool;

/**
 * Weather Tool
 *
 * Simulates getting weather data for a city.
 */
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';

    protected string $description = 'Gets the current weather for a specified city.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'city' => [
                'type' => 'string',
                'description' => 'The city name to get weather for',
            ],
            'unit' => [
                'type' => 'string',
                'enum' => ['celsius', 'fahrenheit'],
                'description' => 'Temperature unit (default: celsius)',
            ],
        ],
        'required' => ['city'],
    ];

    protected function handle(array $arguments): string
    {
        $city = $arguments['city'];
        $unit = $arguments['unit'] ?? 'celsius';

        // Simulated weather data
        // In a real application, you would call a weather API here
        $temp = rand(15, 30);
        if ($unit === 'fahrenheit') {
            $temp = ($temp * 9 / 5) + 32;
        }

        $conditions = ['sunny', 'cloudy', 'rainy', 'partly cloudy'][rand(0, 3)];

        return json_encode([
            'city' => $city,
            'temperature' => $temp,
            'unit' => $unit,
            'conditions' => $conditions,
            'humidity' => rand(40, 80) . '%',
            'wind_speed' => rand(5, 25) . ' km/h',
        ]);
    }
}
