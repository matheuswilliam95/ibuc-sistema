<?php

namespace App\Calendar;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class IbgeMunicipalities
{
    public const STATES = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia',
        'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás',
        'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
        'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí',
        'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul',
        'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo',
        'SE' => 'Sergipe', 'TO' => 'Tocantins',
    ];

    /** @return array<int, string> */
    public function inState(string $uf): array
    {
        if (! isset(self::STATES[$uf])) {
            throw new UnexpectedValueException('Estado inválido.');
        }

        return Cache::remember('calendar:ibge:municipalities:'.$uf, now()->addDays(30), function () use ($uf): array {
            $rows = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->get("https://servicodados.ibge.gov.br/api/v1/localidades/estados/{$uf}/municipios", ['orderBy' => 'nome'])
                ->throw()->json();
            if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
                throw new UnexpectedValueException('O IBGE retornou uma lista de municípios inválida.');
            }

            $municipalities = [];
            foreach ($rows as $item) {
                $id = $item['id'] ?? null;
                $name = $item['nome'] ?? null;
                if (! is_int($id) || $id < 1000000 || $id > 9999999 || ! is_string($name) || trim($name) === '' || mb_strlen($name) > 120) {
                    throw new UnexpectedValueException('O IBGE retornou um município inválido.');
                }
                $municipalities[$id] = $name;
            }

            return $municipalities;
        });
    }
}
