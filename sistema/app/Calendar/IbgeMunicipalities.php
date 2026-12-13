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

    /** @return array<int, array{name: string, uf: string}> */
    public function all(): array
    {
        return Cache::flexible('calendar:ibge:municipalities:all', [now()->addDays(30), now()->addDays(180)], function (): array {
            $rows = Http::acceptJson()->connectTimeout(3)->timeout(12)
                ->get('https://servicodados.ibge.gov.br/api/v1/localidades/municipios', ['orderBy' => 'nome', 'view' => 'nivelado'])
                ->throw()->json();
            if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
                throw new UnexpectedValueException('O IBGE retornou uma lista de municípios inválida.');
            }

            $municipalities = [];
            foreach ($rows as $item) {
                $id = $item['municipio-id'] ?? null;
                $name = $item['municipio-nome'] ?? null;
                $uf = $item['UF-sigla'] ?? null;
                if (! is_int($id) || $id < 1000000 || $id > 9999999
                    || ! is_string($name) || trim($name) === '' || mb_strlen($name) > 120
                    || ! is_string($uf) || ! isset(self::STATES[$uf])) {
                    throw new UnexpectedValueException('O IBGE retornou um município inválido.');
                }
                $municipalities[$id] = ['name' => $name, 'uf' => $uf];
            }

            return $municipalities;
        });
    }
}
