<?php

namespace App\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class GasController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em) {}

    #[Route('/', name: 'gas_index')]
    public function index(Request $request): Response
    {
        $conn = $this->em->getConnection();

        // Resolve configured addresses
        $envAddrs = $_ENV['WALLET_ADDRESSES'] ?? ($_ENV['WALLET_ADDRESS'] ?? null);
        $addresses = $envAddrs
            ? array_values(array_filter(array_map(fn($a) => strtolower(trim($a)), explode(',', $envAddrs))))
            : [];

        $selectedAddress = $request->query->get('address') ? strtolower($request->query->get('address')) : null;
        if ($selectedAddress && !in_array($selectedAddress, $addresses, true)) {
            $selectedAddress = null;
        }

        $addrFilter = $selectedAddress ? 'AND t.wallet_address = :addr' : '';
        $params = $selectedAddress ? ['addr' => $selectedAddress] : [];

        // Summary: year × chain
        $rows = $conn->fetchAllAssociative("
            SELECT
                strftime('%Y', t.block_timestamp) AS year,
                c.name AS chain,
                c.native_token AS token,
                COUNT(*) AS tx_count,
                SUM(t.gas_cost_native) AS total_native,
                SUM(t.gas_cost_usd) AS total_usd
            FROM gas_transaction t
            JOIN chain c ON c.id = t.chain_id
            WHERE t.block_timestamp IS NOT NULL $addrFilter
            GROUP BY year, c.id
            ORDER BY year DESC, c.name
        ", $params);

        // Build structured summary
        $years   = [];
        $chains  = [];
        $summary = [];

        foreach ($rows as $row) {
            $year  = $row['year'];
            $chain = $row['chain'];
            if (!in_array($year,  $years,  true)) $years[]  = $year;
            if (!in_array($chain, $chains, true)) $chains[] = $chain;
            $summary["$year|$chain"] = $row;
        }

        // Totals per year
        $yearTotals = [];
        foreach ($rows as $row) {
            $y = $row['year'];
            $yearTotals[$y]['tx_count']  = ($yearTotals[$y]['tx_count']  ?? 0) + $row['tx_count'];
            $yearTotals[$y]['total_usd'] = ($yearTotals[$y]['total_usd'] ?? 0.0) + (float)$row['total_usd'];
        }

        // Recent transactions
        $txs = $conn->fetchAllAssociative("
            SELECT
                t.tx_hash, t.block_timestamp, t.gas_used, t.gas_price_wei,
                t.gas_cost_native, t.gas_cost_usd,
                c.name AS chain, c.native_token AS token, c.slug AS chain_slug
            FROM gas_transaction t
            JOIN chain c ON c.id = t.chain_id
            WHERE 1=1 $addrFilter
            ORDER BY t.block_timestamp DESC
            LIMIT 500
        ", $params);

        return $this->render('gas/index.html.twig', [
            'years'           => $years,
            'chains'          => $chains,
            'summary'         => $summary,
            'yearTotals'      => $yearTotals,
            'txs'             => $txs,
            'addresses'       => $addresses,
            'selectedAddress' => $selectedAddress,
        ]);
    }
}
